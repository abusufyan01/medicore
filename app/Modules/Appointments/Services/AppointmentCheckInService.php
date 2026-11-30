<?php

declare(strict_types=1);

namespace App\Modules\Appointments\Services;

use App\Modules\Appointments\Events\AppointmentCheckedIn;
use App\Modules\Appointments\Events\AppointmentNoShow;
use App\Modules\Appointments\Models\Appointment;
use App\Modules\Auth\Models\User;
use App\Shared\Exceptions\DomainException;
use App\Shared\Exceptions\ErrorCode;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class AppointmentCheckInService
{
    /**
     * Check in a same-day confirmed/scheduled appointment and assign the next unique daily token
     * for that doctor and appointment date.
     */
    public function checkIn(Appointment $appointment, User $actor, ?Carbon $asOf = null): Appointment
    {
        $now = $asOf ?? now();

        $checkedIn = DB::transaction(function () use ($appointment, $actor, $now): Appointment {
            /** @var Appointment $locked */
            $locked = Appointment::with(['patient', 'doctor.department'])
                ->whereKey($appointment->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! in_array($locked->status, [Appointment::STATUS_CONFIRMED, Appointment::STATUS_SCHEDULED], true)) {
                throw new DomainException(
                    ErrorCode::InvalidState,
                    "Only confirmed or scheduled appointments can be checked in (current status: {$locked->status})."
                );
            }

            if ($locked->appointment_date->format('Y-m-d') !== $now->format('Y-m-d')) {
                throw new DomainException(
                    ErrorCode::InvalidState,
                    'Appointments can only be checked in on the scheduled appointment date.'
                );
            }

            // Lock all same-day appointments for this doctor so token assignment is strictly sequential
            $maxToken = Appointment::where('doctor_id', $locked->doctor_id)
                ->whereDate('appointment_date', $locked->appointment_date->format('Y-m-d'))
                ->whereNotNull('token_number')
                ->lockForUpdate()
                ->max('token_number');

            $nextToken = ((int) $maxToken) + 1;

            $locked->status = Appointment::STATUS_CHECKED_IN;
            $locked->token_number = $nextToken;
            $locked->checked_in_at = $now;
            $locked->checked_in_by = $actor->id;
            $locked->save();

            return $locked->fresh(['patient', 'doctor.department']) ?? $locked;
        });

        AppointmentCheckedIn::dispatch($checkedIn);

        return $checkedIn;
    }

    /**
     * Manually mark an unarrived confirmed/scheduled appointment as no_show and release the slot.
     */
    public function markNoShow(Appointment $appointment, ?string $notes = null): Appointment
    {
        $marked = DB::transaction(function () use ($appointment, $notes): Appointment {
            /** @var Appointment $locked */
            $locked = Appointment::with(['patient', 'doctor.department'])
                ->whereKey($appointment->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! in_array($locked->status, [Appointment::STATUS_CONFIRMED, Appointment::STATUS_SCHEDULED], true)) {
                throw new DomainException(
                    ErrorCode::InvalidState,
                    "Only confirmed or scheduled appointments can be marked as no-show (current status: {$locked->status})."
                );
            }

            $locked->status = Appointment::STATUS_NO_SHOW;
            $locked->is_active = null;
            $locked->no_show_at = now();

            if ($notes !== null && trim($notes) !== '') {
                $locked->notes = trim(($locked->notes ? $locked->notes."\n" : '').'No-show note: '.trim($notes));
            }

            $locked->save();

            return $locked->fresh(['patient', 'doctor.department']) ?? $locked;
        });

        AppointmentNoShow::dispatch($marked);

        return $marked;
    }
}
