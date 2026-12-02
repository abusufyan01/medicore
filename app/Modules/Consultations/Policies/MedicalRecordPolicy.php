<?php

declare(strict_types=1);

namespace App\Modules\Consultations\Policies;

use App\Modules\Access\Policies\BasePolicy;
use App\Modules\Access\Services\CareRelationshipService;
use App\Modules\Appointments\Models\Appointment;
use App\Modules\Auth\Models\User;
use App\Modules\Consultations\Models\Consultation;
use App\Modules\Consultations\Models\MedicalRecord;
use App\Modules\Doctors\Models\Doctor;

class MedicalRecordPolicy extends BasePolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, 'medical_records.view');
    }

    public function view(User $user, MedicalRecord $record): bool
    {
        if (! $this->allows($user, 'medical_records.view')) {
            return false;
        }

        if ($this->isAdmin($user)) {
            return true;
        }

        if ($user->hasRole('patient')) {
            $record->loadMissing('patient');

            return (int) $record->patient->user_id === (int) $user->id;
        }

        if ($user->hasRole('doctor')) {
            return app(CareRelationshipService::class)
                ->canDoctorAccessPatient($user, $record->patient_id);
        }

        return false;
    }

    public function createForPatient(User $user, int $patientId): bool
    {
        if (! $this->allows($user, 'medical_records.create') || ! $user->hasRole('doctor')) {
            return false;
        }

        return $this->isDoctorAssignedToPatient($user, $patientId);
    }

    public function update(User $user, MedicalRecord $record): bool
    {
        if (! $this->allows($user, 'medical_records.update') || ! $user->hasRole('doctor')) {
            return false;
        }

        $record->loadMissing('doctor');

        return (int) $record->doctor->user_id === (int) $user->id
            && $this->isDoctorAssignedToPatient($user, (int) $record->patient_id);
    }

    private function isDoctorAssignedToPatient(User $user, int $patientId): bool
    {
        $doctor = Doctor::where('user_id', $user->id)->first();
        if ($doctor === null) {
            return false;
        }

        $hasAppointment = Appointment::where('doctor_id', $doctor->id)
            ->where('patient_id', $patientId)
            ->whereNotIn('status', [Appointment::STATUS_CANCELLED, Appointment::STATUS_EXPIRED])
            ->exists();

        if ($hasAppointment) {
            return true;
        }

        return Consultation::where('doctor_id', $doctor->id)
            ->where('patient_id', $patientId)
            ->exists();
    }
}
