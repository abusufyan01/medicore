<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Policies;

use App\Modules\Access\Policies\BasePolicy;
use App\Modules\Access\Services\CareRelationshipService;
use App\Modules\Admissions\Models\Admission;
use App\Modules\Auth\Models\User;

class AdmissionPolicy extends BasePolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, 'admissions.view');
    }

    public function view(User $user, Admission $admission): bool
    {
        if (! $this->allows($user, 'admissions.view')) {
            return false;
        }

        if ($this->isAdmin($user) || $user->hasRole('receptionist') || $user->hasRole('nurse')) {
            return true;
        }

        if ($user->hasRole('patient')) {
            return $admission->patient->user_id === $user->id;
        }

        if ($user->hasRole('doctor')) {
            return $admission->admittingDoctor->user_id === $user->id
                || app(CareRelationshipService::class)->canDoctorAccessPatient($user, $admission->patient_id);
        }

        return false;
    }

    /**
     * Receptionist and Admin create admissions.
     */
    public function create(User $user): bool
    {
        if (! $this->allows($user, 'admissions.create')) {
            return false;
        }

        return $this->isAdmin($user) || $user->hasRole('receptionist');
    }

    /**
     * Admin or the assigned admitting doctor updates clinical admission notes or transfers beds.
     */
    public function update(User $user, Admission $admission): bool
    {
        if (! $this->allows($user, 'admissions.manage')) {
            return false;
        }

        if ($this->isAdmin($user)) {
            return true;
        }

        return $user->hasRole('doctor') && $admission->admittingDoctor->user_id === $user->id;
    }

    /**
     * Assigned admitting doctor or Admin discharges an admitted patient.
     */
    public function discharge(User $user, Admission $admission): bool
    {
        return $this->update($user, $admission);
    }
}
