<?php

declare(strict_types=1);

namespace App\Modules\Appointments\Services;

use App\Modules\Appointments\Events\AppointmentCancelled;
use App\Modules\Appointments\Events\AppointmentRescheduled;
use App\Modules\Appointments\Models\Appointment;
use App\Modules\Auth\Models\User;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Services\InvoiceService;
use App\Modules\Billing\Services\RefundService;
use App\Modules\Settings\Services\SettingsService;
use App\Shared\Exceptions\DomainException;
use App\Shared\Exceptions\ErrorCode;
use App\Shared\Sequences\SequenceGenerator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class AppointmentLifecycleService
{
    public function __construct(
        private readonly AppointmentRefundCalculator $refundCalculator,
        private readonly AppointmentBookingService $bookingService,
        private readonly InvoiceService $invoiceService,
        private readonly RefundService $refundService,
        private readonly SettingsService $settingsService,
    ) {}

    /**
     * Cancel an active appointment, free its slot (is_active = null), and issue any tiered billing refund.
     */
    public function cancel(
        Appointment $appointment,
        User $actor,
        string $reason,
        ?string $cancelledBySide = null,
        ?string $overrideReason = null,
        ?Carbon $asOf = null
    ): Appointment {
        $now = $asOf ?? now();

        $cancelled = DB::transaction(function () use (
            $appointment,
            $actor,
            $reason,
            $cancelledBySide,
            $overrideReason,
            $now
        ): Appointment {
            /** @var Appointment $locked */
            $locked = Appointment::with(['patient', 'doctor.department', 'invoice.payments'])
                ->whereKey($appointment->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! in_array($locked->status, [Appointment::STATUS_PENDING_PAYMENT, Appointment::STATUS_CONFIRMED], true)) {
                throw new DomainException(
                    ErrorCode::InvalidState,
                    "Appointments in status '{$locked->status}' cannot be cancelled."
                );
            }

            $isStaff = $actor->hasRole('admin') || $actor->hasRole('receptionist') || $actor->hasRole('doctor');
            $side = $isStaff && ($cancelledBySide === 'hospital' || $actor->hasRole('doctor'))
                ? 'hospital'
                : 'patient';

            $slotStart = Carbon::parse($locked->appointment_date->format('Y-m-d').' '.$locked->start_time);
            $hoursUntil = round($now->diffInMinutes($slotStart, false) / 60.0, 2);
            $cutoffHours = $this->settingsService->getFloat('appointments.patient_cancel_cutoff_hours', 2.0);

            // Patient self-service cut-off enforcement; staff override requires override_reason
            if ($hoursUntil < $cutoffHours) {
                if (! $isStaff) {
                    throw new DomainException(
                        ErrorCode::Forbidden,
                        "Patients cannot cancel an appointment less than {$cutoffHours} hours before start time."
                    );
                }

                if ($side === 'patient' && ($overrideReason === null || trim($overrideReason) === '')) {
                    throw new DomainException(
                        ErrorCode::ValidationFailed,
                        'An override_reason is required when cancelling a patient appointment inside the cut-off window.',
                        ['override_reason' => ['The override_reason field is required within the cut-off window.']]
                    );
                }
            }

            $paidAmount = $locked->invoice !== null ? round((float) $locked->invoice->paid_amount, 2) : 0.0;
            $calc = $this->refundCalculator->calculate($paidAmount, $slotStart, $now, $side);
            $refundAmount = round((float) $calc['refund_amount'], 2);

            if ($locked->invoice !== null) {
                /** @var Invoice $invoice */
                $invoice = Invoice::with('payments')->whereKey($locked->invoice->id)->lockForUpdate()->firstOrFail();

                if ($paidAmount <= 0.0 && $invoice->status !== Invoice::STATUS_CANCELLED) {
                    $this->invoiceService->cancel($invoice, "Appointment {$locked->appointment_number} cancelled: {$reason}");
                } elseif ($refundAmount > 0.0) {
                    /** @var Payment|null $originalPayment */
                    $originalPayment = $invoice->payments
                        ->where('type', Payment::TYPE_PAYMENT)
                        ->where('status', Payment::STATUS_COMPLETED)
                        ->sortByDesc('id')
                        ->first();

                    if ($originalPayment !== null) {
                        $this->refundService->requestRefund(
                            $originalPayment,
                            "apt-cancel-{$locked->id}-{$originalPayment->id}",
                            [
                                'amount' => $refundAmount,
                                'notes' => "Appointment {$locked->appointment_number} cancellation refund ({$calc['percentage']}%): {$reason}",
                            ],
                            $actor
                        );
                    }
                }
            }

            $locked->status = Appointment::STATUS_CANCELLED;
            $locked->is_active = null; // Frees the composite unique slot index immediately
            $locked->cancelled_by = $actor->id;
            $locked->cancelled_by_side = $side;
            $locked->cancelled_at = $now;
            $locked->cancellation_reason = trim($reason);
            $locked->override_reason = $overrideReason !== null && trim($overrideReason) !== '' ? trim($overrideReason) : null;
            $locked->refund_amount = $calc['refund_amount'];
            $locked->save();

            return $locked->fresh(['patient', 'doctor.department', 'invoice.items']) ?? $locked;
        });

        AppointmentCancelled::dispatch($cancelled);

        return $cancelled;
    }

    /**
     * BR-APT-10: Reschedule an appointment to a new slot, linking to the old appointment
     * and transferring any already-paid consultation balance onto the new appointment's invoice.
     *
     * @param  array{
     *   doctor_id?: int|null,
     *   appointment_date: string,
     *   start_time: string,
     *   reason: string,
     *   override_reason?: string|null
     * }  $data
     */
    public function reschedule(Appointment $appointment, User $actor, array $data): Appointment
    {
        [$previous, $replacement] = DB::transaction(function () use ($appointment, $actor, $data): array {
            /** @var Appointment $lockedOld */
            $lockedOld = Appointment::with(['patient', 'doctor.department', 'invoice.payments'])
                ->whereKey($appointment->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! in_array($lockedOld->status, [Appointment::STATUS_PENDING_PAYMENT, Appointment::STATUS_CONFIRMED], true)) {
                throw new DomainException(
                    ErrorCode::InvalidState,
                    "Appointments in status '{$lockedOld->status}' cannot be rescheduled."
                );
            }

            $isStaff = $actor->hasRole('admin') || $actor->hasRole('receptionist');
            $oldStart = Carbon::parse($lockedOld->appointment_date->format('Y-m-d').' '.$lockedOld->start_time);
            $hoursUntil = round(now()->diffInMinutes($oldStart, false) / 60.0, 2);
            $cutoffHours = $this->settingsService->getFloat('appointments.patient_cancel_cutoff_hours', 2.0);

            if ($hoursUntil < $cutoffHours) {
                if (! $isStaff) {
                    throw new DomainException(
                        ErrorCode::Forbidden,
                        "Patients cannot reschedule an appointment less than {$cutoffHours} hours before start time."
                    );
                }

                if (! isset($data['override_reason']) || trim((string) $data['override_reason']) === '') {
                    throw new DomainException(
                        ErrorCode::ValidationFailed,
                        'An override_reason is required when rescheduling inside the cut-off window.',
                        ['override_reason' => ['The override_reason field is required within the cut-off window.']]
                    );
                }
            }

            $oldInvoice = $lockedOld->invoice;
            $paidCarriedOver = $oldInvoice !== null ? round((float) $oldInvoice->paid_amount, 2) : 0.0;

            // Cancel unpaid old invoice before freeing old appointment so BR-APT-04 hold count stays clean
            if ($oldInvoice !== null && $paidCarriedOver <= 0.0 && $oldInvoice->status !== Invoice::STATUS_CANCELLED) {
                $this->invoiceService->cancel($oldInvoice, "Rescheduled from {$lockedOld->appointment_number}");
            }

            // Free old slot first (supports moving to a different time on the same doctor/day)
            $lockedOld->status = Appointment::STATUS_CANCELLED;
            $lockedOld->is_active = null;
            $lockedOld->cancelled_by = $actor->id;
            $lockedOld->cancelled_by_side = $isStaff ? 'hospital' : 'patient';
            $lockedOld->cancelled_at = now();
            $lockedOld->cancellation_reason = 'Rescheduled: '.trim($data['reason']);
            $lockedOld->override_reason = isset($data['override_reason']) && trim((string) $data['override_reason']) !== ''
                ? trim((string) $data['override_reason'])
                : null;
            $lockedOld->save();

            // Book the replacement slot using the booking service
            $newAppointment = $this->bookingService->book([
                'patient_id' => $lockedOld->patient_id,
                'doctor_id' => isset($data['doctor_id']) ? (int) $data['doctor_id'] : $lockedOld->doctor_id,
                'appointment_date' => $data['appointment_date'],
                'start_time' => $data['start_time'],
                'type' => $lockedOld->type,
                'reason' => $lockedOld->reason,
                'notes' => $lockedOld->notes,
            ], $actor);

            $newAppointment->rescheduled_from_id = $lockedOld->id;

            // BR-APT-10: Move paid consultation balance from the old invoice to the new invoice
            if ($paidCarriedOver > 0.0 && $oldInvoice !== null && $newAppointment->invoice !== null) {
                /** @var Invoice $lockedOldInv */
                $lockedOldInv = Invoice::whereKey($oldInvoice->id)->lockForUpdate()->firstOrFail();
                /** @var Invoice $lockedNewInv */
                $lockedNewInv = Invoice::whereKey($newAppointment->invoice->id)->lockForUpdate()->firstOrFail();

                $newTotal = round((float) $lockedNewInv->total, 2);
                $transferable = min($paidCarriedOver, $newTotal);

                // Zero out old invoice paid balance & cancel it so the ledger stays 100% reconciled
                $lockedOldInv->paid_amount = number_format(max(0.0, round($paidCarriedOver - $transferable, 2)), 2, '.', '');
                if ((float) $lockedOldInv->paid_amount === 0.0) {
                    $lockedOldInv->status = Invoice::STATUS_CANCELLED;
                    $lockedOldInv->cancelled_at = now();
                    $lockedOldInv->cancellation_reason = "Payment transferred to {$lockedNewInv->invoice_number}";
                }
                $lockedOldInv->save();

                // Re-link the original completed payment row(s) to the new invoice
                Payment::where('invoice_id', $lockedOldInv->id)
                    ->where('type', Payment::TYPE_PAYMENT)
                    ->where('status', Payment::STATUS_COMPLETED)
                    ->update([
                        'invoice_id' => $lockedNewInv->id,
                        'notes' => "Transferred from {$lockedOldInv->invoice_number} ({$lockedOld->appointment_number})",
                    ]);

                $lockedNewInv->paid_amount = number_format($transferable, 2, '.', '');
                $lockedNewInv->status = $transferable >= $newTotal
                    ? Invoice::STATUS_PAID
                    : Invoice::STATUS_PARTIALLY_PAID;
                $lockedNewInv->save();

                if ($lockedNewInv->status === Invoice::STATUS_PAID) {
                    $newAppointment->status = Appointment::STATUS_CONFIRMED;
                    $newAppointment->hold_expires_at = null;
                    $newAppointment->confirmed_at = now();
                }
            }

            $newAppointment->save();

            return [
                $lockedOld,
                $newAppointment->fresh(['patient', 'doctor.department', 'invoice.items']) ?? $newAppointment,
            ];
        });

        AppointmentRescheduled::dispatch($previous, $replacement);

        return $replacement;
    }
}
