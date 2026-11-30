<?php

declare(strict_types=1);

namespace App\Modules\Appointments\Jobs;

use App\Modules\Appointments\Events\AppointmentNoShow;
use App\Modules\Appointments\Models\Appointment;
use App\Modules\Settings\Services\SettingsService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class MarkNoShows implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function handle(SettingsService $settingsService): void
    {
        $graceMinutes = max(0, $settingsService->getInt('appointments.no_show_grace_minutes', 30));
        $cutoff = now()->subMinutes($graceMinutes);
        $cutoffDate = $cutoff->format('Y-m-d');
        $cutoffTime = $cutoff->format('H:i:s');

        // SQLite- & MySQL-safe filter for appointments whose end_time is at least $graceMinutes in the past
        $candidateIds = Appointment::query()
            ->whereIn('status', [Appointment::STATUS_CONFIRMED, Appointment::STATUS_SCHEDULED])
            ->where(function ($query) use ($cutoffDate, $cutoffTime): void {
                $query->whereDate('appointment_date', '<', $cutoffDate)
                    ->orWhere(function ($sameDay) use ($cutoffDate, $cutoffTime): void {
                        $sameDay->whereDate('appointment_date', '=', $cutoffDate)
                            ->where('end_time', '<=', $cutoffTime);
                    });
            })
            ->pluck('id');

        foreach ($candidateIds as $appointmentId) {
            $marked = DB::transaction(function () use ($appointmentId, $cutoff): ?Appointment {
                /** @var Appointment|null $locked */
                $locked = Appointment::with(['patient', 'doctor.department'])
                    ->whereKey($appointmentId)
                    ->lockForUpdate()
                    ->first();

                if ($locked === null || ! in_array($locked->status, [Appointment::STATUS_CONFIRMED, Appointment::STATUS_SCHEDULED], true)) {
                    return null;
                }

                $slotEnd = Carbon::parse($locked->appointment_date->format('Y-m-d').' '.$locked->end_time);
                if ($slotEnd->gt($cutoff)) {
                    return null;
                }

                $locked->status = Appointment::STATUS_NO_SHOW;
                $locked->is_active = null;
                $locked->no_show_at = now();
                $locked->save();

                return $locked;
            });

            if ($marked !== null) {
                AppointmentNoShow::dispatch($marked);
            }
        }
    }
}
