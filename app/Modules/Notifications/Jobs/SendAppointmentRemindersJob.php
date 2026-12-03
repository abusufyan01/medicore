<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Jobs;

use App\Modules\Appointments\Models\Appointment;
use App\Modules\Notifications\Contracts\SmsSenderInterface;
use App\Modules\Notifications\Services\NotificationDispatcher;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class SendAppointmentRemindersJob implements ShouldQueue
{
    use Queueable;

    public function handle(NotificationDispatcher $dispatcher, SmsSenderInterface $smsSender): void
    {
        $now = now();
        $windowEnd = $now->copy()->addHours(24);

        $fromDate = $now->format('Y-m-d');
        $toDate = $windowEnd->format('Y-m-d');

        // Pre-filter candidate appointments within [today, tomorrow] that haven't had a reminder sent
        $candidateIds = Appointment::query()
            ->whereIn('status', [Appointment::STATUS_CONFIRMED, Appointment::STATUS_SCHEDULED])
            ->whereNull('reminder_sent_at')
            ->whereDate('appointment_date', '>=', $fromDate)
            ->whereDate('appointment_date', '<=', $toDate)
            ->pluck('id');

        foreach ($candidateIds as $appointmentId) {
            DB::transaction(function () use ($appointmentId, $now, $windowEnd, $dispatcher, $smsSender): void {
                /** @var Appointment|null $locked */
                $locked = Appointment::with(['patient.user', 'doctor', 'department'])
                    ->whereKey($appointmentId)
                    ->lockForUpdate()
                    ->first();

                if (
                    $locked === null
                    || $locked->reminder_sent_at !== null
                    || ! in_array($locked->status, [Appointment::STATUS_CONFIRMED, Appointment::STATUS_SCHEDULED], true)
                ) {
                    return;
                }

                $startsAt = Carbon::parse($locked->appointment_date->format('Y-m-d').' '.$locked->start_time);

                // Must be strictly in the future and at most 24 hours away
                if ($startsAt->lte($now) || $startsAt->gt($windowEnd)) {
                    return;
                }

                $locked->reminder_sent_at = now();
                $locked->save();

                $dateStr = $locked->appointment_date->format('Y-m-d');
                $timeStr = substr((string) $locked->start_time, 0, 5);
                $patient = $locked->patient;

                $email = $patient->email ?? $patient->user?->email;
                if ($email !== null && trim($email) !== '') {
                    $dispatcher->queueEmail(
                        eventKey: 'appointment.reminder_24h',
                        recipientEmail: $email,
                        subject: "Appointment Reminder — {$locked->appointment_number}",
                        body: "Dear {$patient->name}, this is a reminder for your upcoming appointment ({$locked->appointment_number}) with {$locked->doctor->name} ({$locked->department->name}) on {$dateStr} at {$timeStr}.",
                        userId: $patient->user_id,
                        notifiable: $locked,
                    );
                }

                if (trim((string) $patient->phone) !== '') {
                    $dispatcher->sendSms(
                        smsSender: $smsSender,
                        eventKey: 'appointment.reminder_24h',
                        recipientPhone: $patient->phone,
                        message: "MediCore Reminder: Appointment {$locked->appointment_number} with {$locked->doctor->name} on {$dateStr} at {$timeStr}.",
                        userId: $patient->user_id,
                        notifiable: $locked,
                    );
                }
            });
        }
    }
}
