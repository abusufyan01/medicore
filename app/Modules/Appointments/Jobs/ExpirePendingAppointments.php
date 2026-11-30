<?php

declare(strict_types=1);

namespace App\Modules\Appointments\Jobs;

use App\Modules\Appointments\Models\Appointment;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Services\InvoiceService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;

class ExpirePendingAppointments implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function handle(InvoiceService $invoiceService): void
    {
        $expiredIds = Appointment::query()
            ->where('status', Appointment::STATUS_PENDING_PAYMENT)
            ->whereNotNull('hold_expires_at')
            ->where('hold_expires_at', '<=', now())
            ->pluck('id');

        foreach ($expiredIds as $appointmentId) {
            DB::transaction(function () use ($appointmentId, $invoiceService): void {
                /** @var Appointment|null $locked */
                $locked = Appointment::with('invoice')
                    ->whereKey($appointmentId)
                    ->lockForUpdate()
                    ->first();

                if ($locked === null || $locked->status !== Appointment::STATUS_PENDING_PAYMENT) {
                    return;
                }

                if ($locked->hold_expires_at === null || $locked->hold_expires_at->gt(now())) {
                    return;
                }

                // Cancel unpaid linked consultation invoice so no orphan open balance remains
                if (
                    $locked->invoice !== null
                    && round((float) $locked->invoice->paid_amount, 2) <= 0.0
                    && in_array($locked->invoice->status, [Invoice::STATUS_DRAFT, Invoice::STATUS_ISSUED], true)
                ) {
                    $invoiceService->cancel(
                        $locked->invoice,
                        "Payment hold expired for {$locked->appointment_number}"
                    );
                }

                $locked->status = Appointment::STATUS_EXPIRED;
                $locked->is_active = null; // Frees the unique slot index immediately
                $locked->save();
            });
        }
    }
}
