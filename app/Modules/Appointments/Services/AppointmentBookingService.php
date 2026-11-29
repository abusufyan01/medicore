<?php

declare(strict_types=1);

namespace App\Modules\Appointments\Services;

use App\Modules\Appointments\Events\AppointmentBooked;
use App\Modules\Appointments\Models\Appointment;
use App\Modules\Auth\Models\User;
use App\Modules\Billing\Models\Service;
use App\Modules\Billing\Services\InvoiceService;
use App\Modules\Doctors\Models\Doctor;
use App\Modules\Doctors\Models\DoctorSchedule;
use App\Modules\Patients\Models\Patient;
use App\Modules\Settings\Services\SettingsService;
use App\Shared\Exceptions\DomainException;
use App\Shared\Exceptions\ErrorCode;
use App\Shared\Sequences\SequenceGenerator;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class AppointmentBookingService
{
    public function __construct(
        private readonly SequenceGenerator $sequenceGenerator,
        private readonly SettingsService $settingsService,
        private readonly InvoiceService $invoiceService,
    ) {}

    /**
     * Book a slot atomically: validate schedule & BR-APT-04, hold pending_payment,
     * generate consultation fee snapshot invoice, and dispatch AppointmentBooked after commit.
     *
     * @param  array{
     *   patient_id?: int|null,
     *   doctor_id: int,
     *   appointment_date: string,
     *   start_time: string,
     *   type?: string,
     *   reason?: string|null,
     *   notes?: string|null
     * }  $data
     */
    public function book(array $data, User $actor): Appointment
    {
        $patient = $this->resolveTargetPatient($data, $actor);

        /** @var Doctor $doctor */
        $doctor = Doctor::with(['user', 'department'])->findOrFail((int) $data['doctor_id']);

        if (! $doctor->is_active) {
            throw new DomainException(
                ErrorCode::InvalidState,
                'Selected doctor is currently inactive and cannot accept appointments.'
            );
        }

        $dateStr = Carbon::parse($data['appointment_date'])->format('Y-m-d');
        $startCarbon = Carbon::parse("{$dateStr} {$data['start_time']}");

        if ($startCarbon->lte(now())) {
            throw new DomainException(
                ErrorCode::ValidationFailed,
                'Appointment date and start time must be in the future.',
                ['start_time' => ['Appointment slot must be in the future.']]
            );
        }

        $slotMinutes = $this->validateDoctorSlot($doctor, $startCarbon);
        $startTime = $startCarbon->format('H:i:s');
        $endTime = $startCarbon->copy()->addMinutes($slotMinutes)->format('H:i:s');

        try {
            $appointment = DB::transaction(function () use (
                $patient,
                $doctor,
                $actor,
                $dateStr,
                $startTime,
                $endTime,
                $data
            ): Appointment {
                // BR-APT-04: Patient cannot book overlapping active appointments or exceed unpaid hold limit
                $this->enforcePatientBookingRules($patient, $dateStr, $startTime, $endTime);

                $holdMinutes = max(5, $this->settingsService->getInt('appointments.hold_minutes', 15));
                $feeSnapshot = number_format((float) $doctor->consultation_fee, 2, '.', '');
                $doctorName = $doctor->user->name;

                $appointment = Appointment::create([
                    'appointment_number' => $this->sequenceGenerator->next('appointment'),
                    'patient_id' => $patient->id,
                    'doctor_id' => $doctor->id,
                    'department_id' => $doctor->department_id,
                    'booked_by' => $actor->id,
                    'appointment_date' => $dateStr,
                    'start_time' => $startTime,
                    'end_time' => $endTime,
                    'type' => $data['type'] ?? 'in_person',
                    'status' => Appointment::STATUS_PENDING_PAYMENT,
                    'is_active' => true,
                    'consultation_fee_snapshot' => $feeSnapshot,
                    'hold_expires_at' => now()->addMinutes($holdMinutes),
                    'reason' => isset($data['reason']) && trim($data['reason']) !== '' ? trim($data['reason']) : null,
                    'notes' => isset($data['notes']) && trim($data['notes']) !== '' ? trim($data['notes']) : null,
                ]);

                $catalogService = Service::where('code', 'CONS-SPEC')->first()
                    ?? Service::where('category', 'consultation')->where('is_active', true)->first();

                $invoice = $this->invoiceService->create([
                    'patient_id' => $patient->id,
                    'appointment_id' => $appointment->id,
                    'issue_immediately' => true,
                    'notes' => "Consultation fee for {$appointment->appointment_number} ({$doctorName})",
                    'items' => [
                        [
                            'service_id' => $catalogService?->id,
                            'description' => "Consultation - {$doctorName} ({$dateStr} ".substr($startTime, 0, 5).')',
                            'quantity' => 1,
                            'unit_price' => $feeSnapshot,
                            'tax_rate' => $catalogService !== null ? $catalogService->tax_rate : '0.00',
                        ],
                    ],
                ], $actor);

                $appointment->invoice_id = $invoice->id;
                $appointment->save();

                return $appointment->load(['patient', 'doctor.user', 'doctor.department', 'invoice.items']);
            });
        } catch (QueryException $e) {
            if ($this->isSlotUniqueViolation($e)) {
                throw new DomainException(
                    ErrorCode::SlotTaken,
                    'This appointment slot has just been booked by another user.'
                );
            }

            throw $e;
        }

        // Dispatched strictly after the transaction commits
        AppointmentBooked::dispatch($appointment);

        return $appointment;
    }

    /**
     * @param  array{patient_id?: int|null}  $data
     */
    private function resolveTargetPatient(array $data, User $actor): Patient
    {
        if ($actor->hasRole('patient') && ! $actor->hasRole('admin') && ! $actor->hasRole('receptionist')) {
            /** @var Patient|null $ownPatient */
            $ownPatient = Patient::where('user_id', $actor->id)->first();
            if ($ownPatient === null) {
                throw new DomainException(
                    ErrorCode::Forbidden,
                    'No patient profile is linked to your account.'
                );
            }

            if (isset($data['patient_id']) && (int) $data['patient_id'] !== $ownPatient->id) {
                throw new DomainException(
                    ErrorCode::Forbidden,
                    'Patients can only book appointments for their own profile.'
                );
            }

            return $ownPatient;
        }

        if (! isset($data['patient_id'])) {
            throw new DomainException(
                ErrorCode::ValidationFailed,
                'A patient_id is required when booking on behalf of a patient.',
                ['patient_id' => ['The patient_id field is required.']]
            );
        }

        /** @var Patient $patient */
        $patient = Patient::findOrFail((int) $data['patient_id']);
        if (! $patient->is_active) {
            throw new DomainException(
                ErrorCode::InvalidState,
                'Inactive patients cannot book new appointments.'
            );
        }

        return $patient;
    }

    /**
     * Validate the requested start_time aligns with an active DoctorSchedule slot on that day of week.
     */
    private function validateDoctorSlot(Doctor $doctor, Carbon $startCarbon): int
    {
        $dayOfWeek = $startCarbon->dayOfWeek; // 0 (Sun) - 6 (Sat)
        $requestedMinutes = ($startCarbon->hour * 60) + $startCarbon->minute;

        $schedules = DoctorSchedule::where('doctor_id', $doctor->id)
            ->where('day_of_week', $dayOfWeek)
            ->where('is_active', true)
            ->get();

        if ($schedules->isEmpty()) {
            throw new DomainException(
                ErrorCode::ValidationFailed,
                'Doctor has no active schedule on the selected day.',
                ['appointment_date' => ['Doctor is not available on this day of the week.']]
            );
        }

        foreach ($schedules as $schedule) {
            [$sh, $sm] = array_map('intval', explode(':', (string) $schedule->start_time));
            [$eh, $em] = array_map('intval', explode(':', (string) $schedule->end_time));
            $schedStart = ($sh * 60) + $sm;
            $schedEnd = ($eh * 60) + $em;
            $duration = max(5, (int) $schedule->slot_duration_minutes);

            if ($requestedMinutes >= $schedStart && ($requestedMinutes + $duration) <= $schedEnd) {
                if (($requestedMinutes - $schedStart) % $duration === 0 && $startCarbon->second === 0) {
                    return $duration;
                }
            }
        }

        throw new DomainException(
            ErrorCode::ValidationFailed,
            'Requested start time does not match a valid slot in the doctor\'s schedule.',
            ['start_time' => ['Invalid slot start time for the doctor\'s schedule.']]
        );
    }

    /**
     * BR-APT-04: Enforce patient appointment rules (no overlapping active bookings & max pending unpaid holds).
     */
    private function enforcePatientBookingRules(Patient $patient, string $dateStr, string $startTime, string $endTime): void
    {
        // 1. Overlapping active appointment check across any doctor
        $hasOverlap = Appointment::where('patient_id', $patient->id)
            ->whereDate('appointment_date', $dateStr)
            ->where('is_active', true)
            ->whereIn('status', Appointment::ACTIVE_STATUSES)
            ->where('start_time', '<', $endTime)
            ->where('end_time', '>', $startTime)
            ->lockForUpdate()
            ->exists();

        if ($hasOverlap) {
            throw new DomainException(
                ErrorCode::InvalidState,
                'Patient already has an overlapping active appointment during this time slot.'
            );
        }

        // 2. Maximum concurrent unpaid pending_payment holds per patient
        $maxPendingHolds = max(1, $this->settingsService->getInt('appointments.max_pending_holds', 2));
        $pendingCount = Appointment::where('patient_id', $patient->id)
            ->where('status', Appointment::STATUS_PENDING_PAYMENT)
            ->where('is_active', true)
            ->count();

        if ($pendingCount >= $maxPendingHolds) {
            throw new DomainException(
                ErrorCode::InvalidState,
                "Patient already has {$pendingCount} unpaid pending appointment(s). Complete or cancel existing holds before booking again."
            );
        }
    }

    private function isSlotUniqueViolation(QueryException $e): bool
    {
        $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());
        $message = $e->getMessage();

        return $sqlState === '23000'
            || str_contains($message, 'appointments_doctor_slot_active_unique')
            || str_contains($message, 'Duplicate entry')
            || str_contains($message, 'UNIQUE constraint failed: appointments.doctor_id');
    }
}
