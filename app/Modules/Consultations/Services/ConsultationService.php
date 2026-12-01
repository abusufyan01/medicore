<?php

declare(strict_types=1);

namespace App\Modules\Consultations\Services;

use App\Modules\Appointments\Models\Appointment;
use App\Modules\Auth\Models\User;
use App\Modules\Consultations\Events\ConsultationCompleted;
use App\Modules\Consultations\Events\ConsultationStarted;
use App\Modules\Consultations\Models\Consultation;
use App\Modules\Consultations\Models\ConsultationAddendum;
use App\Modules\Consultations\Models\ConsultationDiagnosis;
use App\Modules\Consultations\Models\Vital;
use App\Shared\Exceptions\DomainException;
use App\Shared\Exceptions\ErrorCode;
use App\Shared\Sequences\SequenceGenerator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ConsultationService
{
    public function __construct(
        private readonly SequenceGenerator $sequenceGenerator,
    ) {}

    /**
     * BR-APT-09 & BR-CON-01: Start a consultation from a checked_in appointment
     * and transition the appointment to in_consultation.
     *
     * @param  array<string, mixed>  $initialData
     */
    public function start(Appointment $appointment, User $doctorUser, array $initialData = []): Consultation
    {
        $consultation = DB::transaction(function () use ($appointment, $doctorUser, $initialData): Consultation {
            /** @var Appointment $lockedAppointment */
            $lockedAppointment = Appointment::with(['patient', 'doctor.department'])
                ->whereKey($appointment->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedAppointment->status !== Appointment::STATUS_CHECKED_IN) {
                throw new DomainException(
                    ErrorCode::InvalidState,
                    "Consultation can only be started from a checked_in appointment (current status: {$lockedAppointment->status})."
                );
            }

            if (Consultation::where('appointment_id', $lockedAppointment->id)->exists()) {
                throw new DomainException(
                    ErrorCode::InvalidState,
                    'A consultation already exists for this appointment.'
                );
            }

            $consultation = Consultation::create([
                'consultation_number' => $this->sequenceGenerator->next('consultation'),
                'appointment_id' => $lockedAppointment->id,
                'patient_id' => $lockedAppointment->patient_id,
                'doctor_id' => $lockedAppointment->doctor_id,
                'department_id' => $lockedAppointment->department_id,
                'status' => Consultation::STATUS_IN_PROGRESS,
                'symptoms' => isset($initialData['symptoms']) && is_string($initialData['symptoms']) ? trim($initialData['symptoms']) : null,
                'examination_notes' => isset($initialData['examination_notes']) && is_string($initialData['examination_notes']) ? trim($initialData['examination_notes']) : null,
                'treatment_plan' => isset($initialData['treatment_plan']) && is_string($initialData['treatment_plan']) ? trim($initialData['treatment_plan']) : null,
                'follow_up_date' => $initialData['follow_up_date'] ?? null,
                'follow_up_instructions' => isset($initialData['follow_up_instructions']) && is_string($initialData['follow_up_instructions']) ? trim($initialData['follow_up_instructions']) : null,
                'started_at' => now(),
            ]);

            if (isset($initialData['vitals']) && is_array($initialData['vitals'])) {
                /** @var array<string, mixed> $vitalsData */
                $vitalsData = $initialData['vitals'];
                $this->upsertVitals($consultation, $doctorUser, $vitalsData);
            }

            if (isset($initialData['diagnoses']) && is_array($initialData['diagnoses'])) {
                /** @var list<array{diagnosis_id: int, type?: string, notes?: string|null}> $diagnosesData */
                $diagnosesData = $initialData['diagnoses'];
                $this->syncDiagnoses($consultation, $diagnosesData);
            }

            $lockedAppointment->status = Appointment::STATUS_IN_CONSULTATION;
            $lockedAppointment->save();

            return $consultation->load(['appointment', 'patient', 'doctor.department', 'vital', 'consultationDiagnoses.diagnosis', 'addenda.author']);
        });

        ConsultationStarted::dispatch($consultation);

        return $consultation;
    }

    /**
     * BR-CON-03: Update clinical notes, vitals, and diagnoses while consultation is in_progress.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Consultation $consultation, User $doctorUser, array $data): Consultation
    {
        return DB::transaction(function () use ($consultation, $doctorUser, $data): Consultation {
            /** @var Consultation $locked */
            $locked = Consultation::whereKey($consultation->id)->lockForUpdate()->firstOrFail();

            if ($locked->isCompleted()) {
                throw new DomainException(
                    ErrorCode::InvalidState,
                    'Completed consultations are locked. Record additional clinical notes as an addendum.'
                );
            }

            foreach (['symptoms', 'examination_notes', 'treatment_plan', 'follow_up_instructions'] as $textField) {
                if (array_key_exists($textField, $data)) {
                    $val = $data[$textField];
                    $locked->{$textField} = is_string($val) && trim($val) !== '' ? trim($val) : null;
                }
            }

            if (array_key_exists('follow_up_date', $data)) {
                $locked->follow_up_date = $data['follow_up_date'] !== null && $data['follow_up_date'] !== ''
                    ? Carbon::parse((string) $data['follow_up_date'])
                    : null;
            }

            $locked->save();

            if (isset($data['vitals']) && is_array($data['vitals'])) {
                /** @var array<string, mixed> $vitalsData */
                $vitalsData = $data['vitals'];
                $this->upsertVitals($locked, $doctorUser, $vitalsData);
            }

            if (isset($data['diagnoses']) && is_array($data['diagnoses'])) {
                /** @var list<array{diagnosis_id: int, type?: string, notes?: string|null}> $diagnosesData */
                $diagnosesData = $data['diagnoses'];
                $this->syncDiagnoses($locked, $diagnosesData);
            }

            return $locked->fresh(['appointment', 'patient', 'doctor.department', 'vital', 'consultationDiagnoses.diagnosis', 'addenda.author']) ?? $locked;
        });
    }

    /**
     * BR-CON-03 & T-09: Lock consultation as completed and mark the linked appointment completed.
     */
    public function complete(Consultation $consultation): Consultation
    {
        $completed = DB::transaction(function () use ($consultation): Consultation {
            /** @var Consultation $locked */
            $locked = Consultation::whereKey($consultation->id)->lockForUpdate()->firstOrFail();

            if ($locked->isCompleted()) {
                throw new DomainException(
                    ErrorCode::InvalidState,
                    'This consultation has already been completed.'
                );
            }

            $locked->status = Consultation::STATUS_COMPLETED;
            $locked->completed_at = now();
            $locked->save();

            /** @var Appointment $appointment */
            $appointment = Appointment::whereKey($locked->appointment_id)->lockForUpdate()->firstOrFail();
            $appointment->status = Appointment::STATUS_COMPLETED;
            $appointment->save();

            return $locked->fresh(['appointment', 'patient', 'doctor.department', 'vital', 'consultationDiagnoses.diagnosis', 'addenda.author']) ?? $locked;
        });

        ConsultationCompleted::dispatch($completed);

        return $completed;
    }

    /**
     * BR-CON-04 & T-09: Append an immutable addendum to a completed consultation.
     */
    public function addAddendum(Consultation $consultation, User $doctorUser, string $content): ConsultationAddendum
    {
        return DB::transaction(function () use ($consultation, $doctorUser, $content): ConsultationAddendum {
            /** @var Consultation $locked */
            $locked = Consultation::whereKey($consultation->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isCompleted()) {
                throw new DomainException(
                    ErrorCode::InvalidState,
                    'Addenda can only be added after a consultation has been completed. Update the consultation directly while in progress.'
                );
            }

            $addendum = ConsultationAddendum::create([
                'consultation_id' => $locked->id,
                'authored_by' => $doctorUser->id,
                'content' => trim($content),
                'authored_at' => now(),
            ]);

            return $addendum->load('author');
        });
    }

    /**
     * @param  array<string, mixed>  $vitalsData
     */
    private function upsertVitals(Consultation $consultation, User $actor, array $vitalsData): void
    {
        $payload = [
            'patient_id' => $consultation->patient_id,
            'recorded_by' => $actor->id,
        ];

        $fields = [
            'systolic_bp',
            'diastolic_bp',
            'pulse_bpm',
            'temperature_c',
            'respiratory_rate',
            'spo2_percent',
            'weight_kg',
            'height_cm',
        ];

        foreach ($fields as $field) {
            if (array_key_exists($field, $vitalsData)) {
                $payload[$field] = $vitalsData[$field];
            }
        }

        Vital::updateOrCreate(
            ['consultation_id' => $consultation->id],
            $payload
        );
    }

    /**
     * @param  list<array{diagnosis_id: int, type?: string, notes?: string|null}>  $diagnosesData
     */
    private function syncDiagnoses(Consultation $consultation, array $diagnosesData): void
    {
        ConsultationDiagnosis::where('consultation_id', $consultation->id)->delete();

        foreach ($diagnosesData as $row) {
            ConsultationDiagnosis::create([
                'consultation_id' => $consultation->id,
                'diagnosis_id' => (int) $row['diagnosis_id'],
                'type' => $row['type'] ?? 'primary',
                'notes' => isset($row['notes']) && trim((string) $row['notes']) !== '' ? trim((string) $row['notes']) : null,
            ]);
        }
    }
}
