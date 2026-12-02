<?php

declare(strict_types=1);

namespace App\Modules\Consultations\Policies;

use App\Modules\Access\Policies\BasePolicy;
use App\Modules\Access\Services\CareRelationshipService;
use App\Modules\Auth\Models\User;
use App\Modules\Consultations\Models\Consultation;
use App\Modules\Consultations\Models\Prescription;

class PrescriptionPolicy extends BasePolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, 'prescriptions.view');
    }

    public function view(User $user, Prescription $prescription): bool
    {
        if (! $this->allows($user, 'prescriptions.view')) {
            return false;
        }

        if ($this->isAdmin($user) || $user->hasRole('pharmacist')) {
            return true;
        }

        if ($user->hasRole('doctor')) {
            return app(CareRelationshipService::class)
                ->canDoctorAccessPatient($user, $prescription->patient_id);
        }

        if ($user->hasRole('patient')) {
            return $prescription->patient->user_id === $user->id;
        }

        return false;
    }

    /**
     * BR-CON-05: Only the assigned doctor of the consultation may issue a prescription.
     */
    public function createForConsultation(User $user, Consultation $consultation): bool
    {
        if (! $this->allows($user, 'prescriptions.create')) {
            return false;
        }

        return $user->hasRole('doctor') && $consultation->doctor->user_id === $user->id;
    }

    /**
     * BR-CON-05: Only the prescribing doctor may cancel their prescription.
     */
    public function cancel(User $user, Prescription $prescription): bool
    {
        if (! $this->allows($user, 'prescriptions.cancel')) {
            return false;
        }

        return $user->hasRole('doctor') && $prescription->doctor->user_id === $user->id;
    }
}
