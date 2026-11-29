<?php

declare(strict_types=1);

namespace App\Modules\Appointments\Policies;

use App\Modules\Access\Policies\BasePolicy;
use App\Modules\Appointments\Models\Appointment;
use App\Modules\Auth\Models\User;

class AppointmentPolicy extends BasePolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, 'appointments.view');
    }

    public function view(User $user, Appointment $appointment): bool
    {
        if (! $this->allows($user, 'appointments.view')) {
            return false;
        }

        if ($this->isAdmin($user) || $user->hasRole('receptionist')) {
            return true;
        }

        if ($user->hasRole('doctor')) {
            return $appointment->doctor->user_id === $user->id;
        }

        if ($user->hasRole('patient')) {
            return $appointment->patient->user_id === $user->id;
        }

        return false;
    }

    public function create(User $user): bool
    {
        return $this->allows($user, 'appointments.create');
    }
}
