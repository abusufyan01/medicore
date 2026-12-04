<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Services;

use App\Modules\Admissions\Events\PatientAdmitted;
use App\Modules\Admissions\Events\PatientTransferred;
use App\Modules\Admissions\Models\Admission;
use App\Modules\Admissions\Models\Bed;
use App\Modules\Admissions\Models\BedTransfer;
use App\Modules\Auth\Models\User;
use App\Modules\Doctors\Models\Doctor;
use App\Modules\Patients\Models\Patient;
use App\Shared\Exceptions\DomainException;
use App\Shared\Exceptions\ErrorCode;
use App\Shared\Sequences\SequenceGenerator;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class AdmissionService
{
    public function __construct(
        private readonly SequenceGenerator $sequenceGenerator,
    ) {}

    /**
     * Admit a patient into an available bed with active_bed_key & active_patient_key guards.
     *
     * @param  array<string, mixed>  $data
     */
    public function admit(User $actor, array $data): Admission
    {
        try {
            $admission = DB::transaction(function () use ($actor, $data): Admission {
                $patientId = (int) $data['patient_id'];
                $bedId = (int) $data['bed_id'];
                $doctorId = (int) $data['admitting_doctor_id'];

                /** @var Patient $patient */
                $patient = Patient::whereKey($patientId)->lockForUpdate()->firstOrFail();
                if (! $patient->is_active) {
                    throw new DomainException(
                        ErrorCode::InvalidState,
                        'Inactive patients cannot be admitted.'
                    );
                }

                // Guard: patient cannot have two simultaneous active admissions
                $alreadyAdmitted = Admission::where('patient_id', $patient->id)
                    ->where('status', Admission::STATUS_ADMITTED)
                    ->exists();

                if ($alreadyAdmitted) {
                    throw new DomainException(
                        ErrorCode::PatientAlreadyAdmitted,
                        'Patient already has an active inpatient admission.'
                    );
                }

                /** @var Bed $bed */
                $bed = Bed::with('ward')->whereKey($bedId)->lockForUpdate()->firstOrFail();
                if (! $bed->is_active || ! $bed->ward->is_active || $bed->status !== Bed::STATUS_AVAILABLE) {
                    throw new DomainException(
                        ErrorCode::BedOccupied,
                        "Bed {$bed->bed_number} is not available for admission (status: {$bed->status})."
                    );
                }

                /** @var Doctor $doctor */
                $doctor = Doctor::whereKey($doctorId)->firstOrFail();
                $departmentId = isset($data['department_id']) ? (int) $data['department_id'] : $doctor->department_id;

                $bed->status = Bed::STATUS_OCCUPIED;
                $bed->save();

                $admission = Admission::create([
                    'admission_number' => $this->sequenceGenerator->next('admission'),
                    'patient_id' => $patient->id,
                    'admitting_doctor_id' => $doctor->id,
                    'department_id' => $departmentId,
                    'ward_id' => $bed->ward_id,
                    'bed_id' => $bed->id,
                    'admitted_by' => $actor->id,
                    'status' => Admission::STATUS_ADMITTED,
                    'active_bed_key' => $bed->id,
                    'active_patient_key' => $patient->id,
                    'admitted_at' => now(),
                    'admission_reason' => trim((string) $data['admission_reason']),
                    'diagnosis_on_admission' => isset($data['diagnosis_on_admission']) && trim((string) $data['diagnosis_on_admission']) !== ''
                        ? trim((string) $data['diagnosis_on_admission'])
                        : null,
                    'notes' => isset($data['notes']) && trim((string) $data['notes']) !== ''
                        ? trim((string) $data['notes'])
                        : null,
                ]);

                return $admission->load(['patient', 'admittingDoctor.department', 'department', 'ward', 'bed', 'transfers']);
            });
        } catch (QueryException $e) {
            $message = strtolower($e->getMessage());
            if (str_contains($message, 'admissions_active_bed_key_unique')) {
                throw new DomainException(ErrorCode::BedOccupied, 'Selected bed is already occupied by an active admission.');
            }
            if (str_contains($message, 'admissions_active_patient_key_unique')) {
                throw new DomainException(ErrorCode::PatientAlreadyAdmitted, 'Patient already has an active admission.');
            }

            throw $e;
        }

        PatientAdmitted::dispatch($admission);

        BedAvailabilityService::clearCache();

        return $admission;
    }

    /**
     * Update clinical details on an active admission.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Admission $admission, array $data): Admission
    {
        return DB::transaction(function () use ($admission, $data): Admission {
            /** @var Admission $locked */
            $locked = Admission::whereKey($admission->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isAdmitted()) {
                throw new DomainException(
                    ErrorCode::InvalidState,
                    'Only active admissions can be updated.'
                );
            }

            if (array_key_exists('admission_reason', $data)) {
                $locked->admission_reason = trim((string) $data['admission_reason']);
            }
            if (array_key_exists('diagnosis_on_admission', $data)) {
                $locked->diagnosis_on_admission = is_string($data['diagnosis_on_admission']) && trim($data['diagnosis_on_admission']) !== ''
                    ? trim($data['diagnosis_on_admission'])
                    : null;
            }
            if (array_key_exists('notes', $data)) {
                $locked->notes = is_string($data['notes']) && trim($data['notes']) !== ''
                    ? trim($data['notes'])
                    : null;
            }

            $locked->save();

            return $locked->fresh(['patient', 'admittingDoctor.department', 'department', 'ward', 'bed', 'transfers']) ?? $locked;
        });
    }

    /**
     * Transfer an admitted patient from their current bed to a new available bed.
     */
    public function transfer(Admission $admission, User $actor, int $toBedId, string $reason): Admission
    {
        /** @var array{admission: Admission, transfer: BedTransfer} $result */
        $result = DB::transaction(function () use ($admission, $actor, $toBedId, $reason): array {
            /** @var Admission $lockedAdmission */
            $lockedAdmission = Admission::whereKey($admission->id)->lockForUpdate()->firstOrFail();

            if (! $lockedAdmission->isAdmitted()) {
                throw new DomainException(
                    ErrorCode::InvalidState,
                    'Only currently admitted patients can be transferred.'
                );
            }

            if ($lockedAdmission->bed_id === $toBedId) {
                throw new DomainException(
                    ErrorCode::ValidationFailed,
                    'Target bed must be different from the patient\'s current bed.',
                    ['to_bed_id' => ['Patient is already assigned to this bed.']]
                );
            }

            // Lock beds in deterministic ID order to prevent deadlocks
            $firstId = min($lockedAdmission->bed_id, $toBedId);
            $secondId = max($lockedAdmission->bed_id, $toBedId);

            Bed::whereKey($firstId)->lockForUpdate()->first();
            Bed::whereKey($secondId)->lockForUpdate()->first();

            /** @var Bed $oldBed */
            $oldBed = Bed::findOrFail($lockedAdmission->bed_id);
            /** @var Bed $newBed */
            $newBed = Bed::with('ward')->findOrFail($toBedId);

            if (! $newBed->is_active || ! $newBed->ward->is_active || $newBed->status !== Bed::STATUS_AVAILABLE) {
                throw new DomainException(
                    ErrorCode::BedOccupied,
                    "Target bed {$newBed->bed_number} is not available for transfer (status: {$newBed->status})."
                );
            }

            $fromWardId = $lockedAdmission->ward_id;
            $fromBedId = $oldBed->id;

            // Free old bed and occupy new bed
            $oldBed->status = Bed::STATUS_AVAILABLE;
            $oldBed->save();

            $newBed->status = Bed::STATUS_OCCUPIED;
            $newBed->save();

            $lockedAdmission->ward_id = $newBed->ward_id;
            $lockedAdmission->bed_id = $newBed->id;
            $lockedAdmission->active_bed_key = $newBed->id;
            $lockedAdmission->save();

            $transfer = BedTransfer::create([
                'admission_id' => $lockedAdmission->id,
                'from_ward_id' => $fromWardId,
                'from_bed_id' => $fromBedId,
                'to_ward_id' => $newBed->ward_id,
                'to_bed_id' => $newBed->id,
                'transferred_by' => $actor->id,
                'reason' => trim($reason),
                'transferred_at' => now(),
            ]);

            $fresh = $lockedAdmission->fresh([
                'patient',
                'admittingDoctor.department',
                'department',
                'ward',
                'bed',
                'transfers.fromWard',
                'transfers.fromBed',
                'transfers.toWard',
                'transfers.toBed',
            ]) ?? $lockedAdmission;

            return ['admission' => $fresh, 'transfer' => $transfer];
        });

        PatientTransferred::dispatch($result['admission'], $result['transfer']);

        BedAvailabilityService::clearCache();

        return $result['admission'];
    }
}
