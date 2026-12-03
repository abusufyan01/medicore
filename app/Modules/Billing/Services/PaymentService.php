<?php

declare(strict_types=1);

namespace App\Modules\Billing\Services;

use App\Modules\Appointments\Models\Appointment;
use App\Modules\Auth\Models\User;
use App\Modules\Billing\Events\PaymentRecorded;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Shared\Exceptions\DomainException;
use App\Shared\Exceptions\ErrorCode;
use App\Shared\Sequences\SequenceGenerator;
use Illuminate\Support\Facades\DB;

class PaymentService
{
    public function __construct(
        private readonly SequenceGenerator $sequenceGenerator,
    ) {}

    /**
     * Record an idempotent payment against an issued or partially paid invoice.
     *
     * @param  array{type?: string, amount: float|int|string, method: string, reference?: string|null, notes?: string|null}  $data
     * @return array{payment: Payment, invoice: Invoice, replayed: bool}
     */
    public function record(Invoice $invoice, string $idempotencyKey, array $data, User $actor): array
    {
        $cleanKey = trim($idempotencyKey);
        if ($cleanKey === '') {
            throw new DomainException(
                ErrorCode::ValidationFailed,
                'An Idempotency-Key header is required when recording a payment.',
                ['Idempotency-Key' => ['The Idempotency-Key header is required.']]
            );
        }

        return DB::transaction(function () use ($invoice, $cleanKey, $data, $actor): array {
            /** @var Invoice $lockedInvoice */
            $lockedInvoice = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();

            // 1. Idempotency check: return existing payment without mutating balance
            /** @var Payment|null $existing */
            $existing = Payment::where('invoice_id', $lockedInvoice->id)
                ->where('idempotency_key', $cleanKey)
                ->first();

            if ($existing !== null) {
                return [
                    'payment' => $existing,
                    'invoice' => $lockedInvoice->load(['patient', 'items']),
                    'replayed' => true,
                ];
            }

            // 2. Invoice must be issued or partially paid
            if (! in_array($lockedInvoice->status, [Invoice::STATUS_ISSUED, Invoice::STATUS_PARTIALLY_PAID], true)) {
                throw new DomainException(
                    ErrorCode::InvalidState,
                    "Payments can only be recorded on issued or partially paid invoices (current status: {$lockedInvoice->status})."
                );
            }

            // 3. Overpayment check
            $amount = round((float) $data['amount'], 2);
            $currentPaid = round((float) $lockedInvoice->paid_amount, 2);
            $total = round((float) $lockedInvoice->total, 2);
            $remainingBalance = round($total - $currentPaid, 2);

            if ($amount > $remainingBalance) {
                throw new DomainException(
                    ErrorCode::ValidationFailed,
                    "Payment amount ({$amount}) exceeds remaining invoice balance ({$remainingBalance}).",
                    ['amount' => ["Amount cannot exceed remaining balance of {$remainingBalance}."]]
                );
            }

            $payment = Payment::create([
                'payment_number' => $this->sequenceGenerator->next('payment'),
                'invoice_id' => $lockedInvoice->id,
                'recorded_by' => $actor->id,
                'idempotency_key' => $cleanKey,
                'type' => $data['type'] ?? Payment::TYPE_PAYMENT,
                'amount' => number_format($amount, 2, '.', ''),
                'method' => $data['method'],
                'reference' => isset($data['reference']) && trim($data['reference']) !== '' ? trim($data['reference']) : null,
                'status' => Payment::STATUS_COMPLETED,
                'notes' => isset($data['notes']) && trim($data['notes']) !== '' ? trim($data['notes']) : null,
                'paid_at' => now(),
            ]);

            $newPaid = round($currentPaid + $amount, 2);
            $lockedInvoice->paid_amount = number_format($newPaid, 2, '.', '');
            $lockedInvoice->status = $newPaid >= $total
                ? Invoice::STATUS_PAID
                : Invoice::STATUS_PARTIALLY_PAID;
            $lockedInvoice->save();

            $newPaid = round($currentPaid + $amount, 2);
            $lockedInvoice->paid_amount = number_format($newPaid, 2, '.', '');
            $lockedInvoice->status = $newPaid >= $total
                ? Invoice::STATUS_PAID
                : Invoice::STATUS_PARTIALLY_PAID;
            $lockedInvoice->save();

            if ($lockedInvoice->status === Invoice::STATUS_PAID && $lockedInvoice->appointment_id !== null) {
                Appointment::whereKey($lockedInvoice->appointment_id)
                    ->where('status', Appointment::STATUS_PENDING_PAYMENT)
                    ->update([
                        'status' => Appointment::STATUS_CONFIRMED,
                        'hold_expires_at' => null,
                        'confirmed_at' => now(),
                    ]);
            }
            PaymentRecorded::dispatch($payment);

            return [
                'payment' => $payment,
                'invoice' => $lockedInvoice->load(['patient', 'items']),
                'replayed' => false,
            ];
        });
    }
}
