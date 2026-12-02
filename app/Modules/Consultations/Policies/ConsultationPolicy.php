<?php

declare(strict_types=1);

namespace App\Modules\Consultations\Policies;

use App\Modules\Access\Policies\BasePolicy;
use App\Modules\Access\Services\CareRelationshipService;
use App\Modules\Appointments\Models\Appointment;
use App\Modules\Auth\Models\User;
use App\Modules\Consultations\Models\Consultation;

class ConsultationPolicy extends BasePolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, 'consultations.view');
    }

    public function view(User $user, Consultation $consultation): bool
    {
        if (! $this->allows($user, 'consultations.view')) {
            return false;
        }

        if ($this->isAdmin($user)) {
            return true;
        }

        if ($user->hasRole('doctor')) {
            return app(CareRelationshipService::class)
                ->canDoctorAccessPatient($user, $consultation->patient_id);
        }

        if ($user->hasRole('patient')) {
            return $consultation->patient->user_id === $user->id;
        }

        return false;
    }

    /**
     * BR-CON-02: Only the doctor assigned to the appointment may start a consultation.
     */
    public function startFromAppointment(User $user, Appointment $appointment): bool
    {
        if (! $this->allows($user, 'consultations.create')) {
            return false;
        }

        return $user->hasRole('doctor') && $appointment->doctor->user_id === $user->id;
    }

    /**
     * BR-CON-02: Only the assigned doctor may update, complete, or append addenda.
     */
    public function modify(User $user, Consultation $consultation): bool
    {
        if (! $this->allows($user, 'consultations.update')) {
            return false;
        }

        return $user->hasRole('doctor') && $consultation->doctor->user_id === $user->id;
    }
}
