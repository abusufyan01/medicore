<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Services;

use App\Modules\Admissions\Events\PatientDischarged;
use App\Modules\Admissions\Models\Admission;
use App\Modules\Admissions\Models\Bed;
use App\Modules\Admissions\Models\BedTransfer;
use App\Modules\Admissions\Models\Ward;
use App\Modules\Auth\Models\User;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\InvoiceItem;
use App\Shared\Exceptions\DomainException;
use App\Shared\Exceptions\ErrorCode;
use App\Shared\Sequences\SequenceGenerator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class DischargeService
{
    public function __construct(
        private readonly SequenceGenerator $sequenceGenerator,
    ) {}

    /**
     * Discharge an inpatient:
     * 1. Validate discharged_at >= admitted_at
     * 2. Compute bed charges = days (rounded up, min 1) x ward daily_rate and attach to admission invoice
     * 3. Enforce clearance rule (block if unpaid balance unless Admin overrides with reason)
     * 4. Free bed and release active_bed_key & active_patient_key
     *
     * @param  array{
     *   discharge_diagnosis: string,
     *   discharge_condition: string,
     *   discharge_summary: string,
     *   discharge_instructions?: string|null,
     *   discharged_at?: string|null,
     *   override_clearance?: bool,
     *   clearance_override_reason?: string|null
     * }  $data
     */
    public function discharge(Admission $admission, User $actor, array $data): Admission
    {
        // Transaction 1: Validate timestamps & persist bed charges to the admission invoice
        $invoice = DB::transaction(function () use ($admission, $actor, $data): Invoice {
            /** @var Admission $locked */
            $locked = Admission::with(['ward', 'transfers.fromWard', 'transfers.toWard'])
                ->whereKey($admission->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $locked->isAdmitted()) {
                throw new DomainException(
                    ErrorCode::InvalidState,
                    "Only currently admitted patients can be discharged (current status: {$locked->status})."
                );
            }

            $dischargedAt = isset($data['discharged_at']) && $data['discharged_at'] !== ''
                ? Carbon::parse((string) $data['discharged_at'])
                : now();

            if ($dischargedAt->lt($locked->admitted_at)) {
                throw new DomainException(
                    ErrorCode::ValidationFailed,
                    'Discharge time cannot be earlier than the admission time.',
                    ['discharged_at' => ['Discharge timestamp must be on or after admitted_at.']]
                );
            }

            $chargeSegments = $this->calculateStaySegments($locked, $dischargedAt);

            return $this->syncBedChargesToInvoice($locked, $actor, $chargeSegments);
        });

        // Transaction 2: Enforce financial clearance, release bed, and mark admission discharged
        /** @var array{admission: Admission, invoice: Invoice} $result */
        $result = DB::transaction(function () use ($admission, $actor, $data, $invoice): array {
            /** @var Admission $locked */
            $locked = Admission::whereKey($admission->id)->lockForUpdate()->firstOrFail();

            $dischargedAt = isset($data['discharged_at']) && $data['discharged_at'] !== ''
                ? Carbon::parse((string) $data['discharged_at'])
                : now();

            $balanceDueStr = $invoice->balanceDue();
            $balanceDue = (float) $balanceDueStr;
            $override = (bool) ($data['override_clearance'] ?? false);
            $overrideReason = isset($data['clearance_override_reason'])
                ? trim((string) $data['clearance_override_reason'])
                : '';

            if ($balanceDue > 0.009) {
                if (! $actor->hasRole('admin') || ! $override || $overrideReason === '') {
                    throw new DomainException(
                        ErrorCode::InvalidState,
                        "Discharge blocked due to outstanding balance of {$balanceDueStr} on invoice {$invoice->invoice_number}. Settle payment first or have an Admin override with a reason.",
                        [
                            'clearance' => [
                                "Invoice {$invoice->invoice_number} has an outstanding balance of {$balanceDueStr}.",
                            ],
                        ]
                    );
                }
            }

            /** @var Bed $bed */
            $bed = Bed::whereKey($locked->bed_id)->lockForUpdate()->firstOrFail();
            $bed->status = Bed::STATUS_AVAILABLE;
            $bed->save();

            $locked->status = Admission::STATUS_DISCHARGED;
            $locked->active_bed_key = null;
            $locked->active_patient_key = null;
            $locked->discharged_at = $dischargedAt;
            $locked->discharged_by = $actor->id;
            $locked->discharge_diagnosis = trim($data['discharge_diagnosis']);
            $locked->discharge_condition = trim($data['discharge_condition']);
            $locked->discharge_summary = trim($data['discharge_summary']);
            $locked->discharge_instructions = isset($data['discharge_instructions']) && trim((string) $data['discharge_instructions']) !== ''
                ? trim((string) $data['discharge_instructions'])
                : null;
            $locked->clearance_override_reason = ($balanceDue > 0.009 && $overrideReason !== '') ? $overrideReason : null;
            $locked->save();

            $fresh = $locked->fresh([
                'patient',
                'admittingDoctor.department',
                'department',
                'ward',
                'bed',
                'transfers',
                'invoice.items',
            ]) ?? $locked;

            return ['admission' => $fresh, 'invoice' => $invoice];
        });

        PatientDischarged::dispatch($result['admission'], $result['invoice']);

        BedAvailabilityService::clearCache();

        return $result['admission'];
    }

    /**
     * Compute billable stay segments across ward transfers (or single ward stay).
     * Total stay days = ceil(totalSeconds / 86400), minimum 1 day.
     *
     * @return list<array{ward_id: int, description: string, days: int, daily_rate: string, amount: string}>
     */
    private function calculateStaySegments(Admission $admission, Carbon $dischargedAt): array
    {
        $totalSeconds = max(1, (int) $admission->admitted_at->diffInSeconds($dischargedAt));
        $totalDays = max(1, (int) ceil($totalSeconds / 86400));

        $transfers = $admission->transfers->sortBy('transferred_at')->values();

        if ($transfers->isEmpty()) {
            $ward = $admission->ward;
            $rate = (float) $ward->daily_rate;
            $amount = number_format($totalDays * $rate, 2, '.', '');

            return [[
                'ward_id' => $ward->id,
                'description' => "Ward Bed Charges — {$ward->name} ({$totalDays} day(s) @ {$ward->daily_rate}/day)",
                'days' => $totalDays,
                'daily_rate' => number_format($rate, 2, '.', ''),
                'amount' => $amount,
            ]];
        }

        // Multi-ward stay: allocate rounded-up days per segment, ensuring sum >= totalDays
        $segments = [];
        $cursor = $admission->admitted_at->copy();
        $allocatedDays = 0;

        /** @var BedTransfer $transfer */
        foreach ($transfers as $transfer) {
            $segEnd = $transfer->transferred_at->gt($dischargedAt) ? $dischargedAt : $transfer->transferred_at;
            $segSeconds = max(1, (int) $cursor->diffInSeconds($segEnd));
            $segDays = max(1, (int) ceil($segSeconds / 86400));
            $allocatedDays += $segDays;

            /** @var Ward $ward */
            $ward = $transfer->fromWard;
            $rate = (float) $ward->daily_rate;

            $segments[] = [
                'ward_id' => $ward->id,
                'description' => "Ward Bed Charges — {$ward->name} ({$segDays} day(s) @ {$ward->daily_rate}/day)",
                'days' => $segDays,
                'daily_rate' => number_format($rate, 2, '.', ''),
                'amount' => number_format($segDays * $rate, 2, '.', ''),
            ];

            $cursor = $segEnd->copy();
        }

        $finalSeconds = max(1, (int) $cursor->diffInSeconds($dischargedAt));
        $finalDays = max(1, (int) ceil($finalSeconds / 86400), $totalDays - $allocatedDays);
        $finalWard = $admission->ward;
        $finalRate = (float) $finalWard->daily_rate;

        $segments[] = [
            'ward_id' => $finalWard->id,
            'description' => "Ward Bed Charges — {$finalWard->name} ({$finalDays} day(s) @ {$finalWard->daily_rate}/day)",
            'days' => $finalDays,
            'daily_rate' => number_format($finalRate, 2, '.', ''),
            'amount' => number_format($finalDays * $finalRate, 2, '.', ''),
        ];

        return $segments;
    }

    /**
     * Attach or refresh bed charge line items on the admission's invoice and recalculate totals.
     *
     * @param  list<array{ward_id: int, description: string, days: int, daily_rate: string, amount: string}>  $segments
     */
    private function syncBedChargesToInvoice(Admission $admission, User $actor, array $segments): Invoice
    {
        /** @var Invoice|null $invoice */
        $invoice = Invoice::where('admission_id', $admission->id)
            ->where('status', '!=', Invoice::STATUS_CANCELLED)
            ->lockForUpdate()
            ->first();

        if ($invoice === null) {
            $invoice = Invoice::create([
                'invoice_number' => $this->sequenceGenerator->next('invoice'),
                'patient_id' => $admission->patient_id,
                'admission_id' => $admission->id,
                'created_by' => $actor->id,
                'status' => Invoice::STATUS_ISSUED,
                'subtotal' => '0.00',
                'discount_amount' => '0.00',
                'tax_amount' => '0.00',
                'total' => '0.00',
                'paid_amount' => '0.00',
                'issued_at' => now(),
            ]);
        }

        // Remove any previous provisional bed charge items if a prior discharge attempt was blocked by clearance
        InvoiceItem::where('invoice_id', $invoice->id)
            ->whereNull('service_id')
            ->where('description', 'like', 'Ward Bed Charges — %')
            ->delete();

        foreach ($segments as $seg) {
            InvoiceItem::create([
                'invoice_id' => $invoice->id,
                'service_id' => null,
                'description' => $seg['description'],
                'quantity' => $seg['days'],
                'unit_price' => $seg['daily_rate'],
                'discount_amount' => '0.00',
                'tax_rate' => '0.00',
                'tax_amount' => '0.00',
                'line_total' => $seg['amount'],
            ]);
        }

        // Recalculate invoice totals
        $subtotal = (float) InvoiceItem::where('invoice_id', $invoice->id)->sum('line_total');
        $discount = (float) $invoice->discount_amount;
        $tax = (float) $invoice->tax_amount;
        $total = max(0.0, round($subtotal - $discount + $tax, 2));
        $paid = (float) $invoice->paid_amount;
        $balance = max(0.0, round($total - $paid, 2));

        $invoice->subtotal = number_format($subtotal, 2, '.', '');
        $invoice->total = number_format($total, 2, '.', '');
        $invoice->status = $balance <= 0.009
            ? Invoice::STATUS_PAID
            : ($paid > 0.009 ? Invoice::STATUS_PARTIALLY_PAID : Invoice::STATUS_ISSUED);
        $invoice->save();

        return $invoice->fresh('items') ?? $invoice;
    }
}
