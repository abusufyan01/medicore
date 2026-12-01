<?php

declare(strict_types=1);

use App\Modules\Access\Models\Role;
use App\Modules\Appointments\Models\Appointment;
use App\Modules\Auth\Models\User;
use App\Modules\Consultations\Events\ConsultationCompleted;
use App\Modules\Consultations\Events\ConsultationStarted;
use App\Modules\Consultations\Models\Diagnosis;
use App\Modules\Doctors\Models\Department;
use App\Modules\Doctors\Models\Doctor;
use App\Modules\Doctors\Models\DoctorSchedule;
use App\Modules\Doctors\Models\Specialization;
use App\Modules\Patients\Models\Patient;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;

uses(RefreshDatabase::class);

function makeClinicalActor(string $role): User
{
    $user = User::factory()->create();
    $user->roles()->attach(Role::where('name', $role)->firstOrFail());

    return $user;
}

it('enforces BR-APT-09, BR-CON-01 to 04, and T-09 consultation lock and addenda workflow', function () {
    $this->seed(DatabaseSeeder::class);
    Event::fake([ConsultationStarted::class, ConsultationCompleted::class]);

    $assignedDoctorUser = makeClinicalActor('doctor');
    $otherDoctorUser = makeClinicalActor('doctor');
    $admin = User::where('email', config('hms.admin_email'))->firstOrFail();

    $department = Department::firstOrFail();
    $specialization = Specialization::firstOrFail();

    $assignedDoctor = Doctor::create([
        'user_id' => $assignedDoctorUser->id,
        'department_id' => $department->id,
        'specialization_id' => $specialization->id,
        'license_number' => 'PMC-99101',
        'consultation_fee' => 3000.00,
        'is_active' => true,
    ]);

    Doctor::create([
        'user_id' => $otherDoctorUser->id,
        'department_id' => $department->id,
        'specialization_id' => $specialization->id,
        'license_number' => 'PMC-99102',
        'consultation_fee' => 3000.00,
        'is_active' => true,
    ]);

    $patient = Patient::create([
        'patient_number' => 'P-2026-007001',
        'name' => 'Taimoor Khan',
        'phone' => '03003331100',
        'date_of_birth' => '1986-07-11',
        'gender' => 'male',
        'is_active' => true,
    ]);

    $unpaidApt = Appointment::create([
        'appointment_number' => 'APT-2026-007001',
        'patient_id' => $patient->id,
        'doctor_id' => $assignedDoctor->id,
        'department_id' => $department->id,
        'booked_by' => $admin->id,
        'appointment_date' => now()->format('Y-m-d'),
        'start_time' => '09:00:00',
        'end_time' => '09:30:00',
        'status' => Appointment::STATUS_CONFIRMED,
        'is_active' => true,
        'consultation_fee_snapshot' => '2500.00',
    ]);

    $checkedInApt = Appointment::create([
        'appointment_number' => 'APT-2026-007002',
        'patient_id' => $patient->id,
        'doctor_id' => $assignedDoctor->id,
        'department_id' => $department->id,
        'booked_by' => $admin->id,
        'appointment_date' => now()->format('Y-m-d'),
        'start_time' => '10:00:00',
        'end_time' => '10:30:00',
        'status' => Appointment::STATUS_CHECKED_IN,
        'token_number' => 1,
        'is_active' => true,
        'consultation_fee_snapshot' => '2500.00',
    ]);

    // 1. BR-APT-09 / BR-CON-01: Cannot start consultation from non-checked_in appointment -> 409 INVALID_STATE
    $this->actingAs($assignedDoctorUser)
        ->postJson('/api/v1/consultations', [
            'appointment_id' => $unpaidApt->id,
        ])
        ->assertConflict()
        ->assertJsonPath('error.code', 'INVALID_STATE');

    // 2. BR-CON-02: Other doctor cannot start assigned doctor's consultation -> 403 FORBIDDEN
    $this->actingAs($otherDoctorUser)
        ->postJson('/api/v1/consultations', [
            'appointment_id' => $checkedInApt->id,
        ])
        ->assertForbidden();

    // 3. Assigned doctor starts consultation -> 201, appointment moves to in_consultation
    $startRes = $this->actingAs($assignedDoctorUser)
        ->postJson('/api/v1/consultations', [
            'appointment_id' => $checkedInApt->id,
            'symptoms' => 'Persistent headache and mild dizziness',
        ])
        ->assertCreated()
        ->assertJsonPath('data.status', 'in_progress')
        ->assertJsonPath('data.appointment_status', 'in_consultation');

    $consultationId = (int) $startRes->json('data.id');
    Event::assertDispatched(ConsultationStarted::class);

    // 4. Update symptoms, notes, plan, follow-up, vitals & diagnoses while in_progress
    $hypertension = Diagnosis::where('code', 'I10')->firstOrFail();
    $followUpDate = now()->addDays(14)->format('Y-m-d');

    $this->actingAs($assignedDoctorUser)
        ->patchJson("/api/v1/consultations/{$consultationId}", [
            'examination_notes' => 'Elevated BP on two seated readings',
            'treatment_plan' => 'Low-sodium diet, daily BP log, morning walk',
            'follow_up_date' => $followUpDate,
            'vitals' => [
                'systolic_bp' => 148,
                'diastolic_bp' => 94,
                'pulse_bpm' => 82,
                'temperature_c' => 37.0,
                'spo2_percent' => 98,
                'weight_kg' => 78.5,
            ],
            'diagnoses' => [
                ['diagnosis_id' => $hypertension->id, 'type' => 'primary', 'notes' => 'Newly detected stage 1'],
            ],
        ])
        ->assertOk()
        ->assertJsonPath('data.vitals.systolic_bp', 148)
        ->assertJsonPath('data.diagnoses.0.code', 'I10')
        ->assertJsonPath('data.follow_up_date', $followUpDate);

    // Other doctor cannot edit -> 403
    $this->actingAs($otherDoctorUser)
        ->patchJson("/api/v1/consultations/{$consultationId}", ['symptoms' => 'Unauthorized edit'])
        ->assertForbidden();

    // 5. BR-CON-03 & T-09: Complete consultation -> locks record and marks appointment completed
    $this->actingAs($assignedDoctorUser)
        ->postJson("/api/v1/consultations/{$consultationId}/complete")
        ->assertOk()
        ->assertJsonPath('data.status', 'completed')
        ->assertJsonPath('data.appointment_status', 'completed');

    Event::assertDispatched(ConsultationCompleted::class);

    // 6. T-09: Direct edit after completion is blocked -> 409 INVALID_STATE
    $this->actingAs($assignedDoctorUser)
        ->patchJson("/api/v1/consultations/{$consultationId}", [
            'treatment_plan' => 'Trying to overwrite locked plan',
        ])
        ->assertConflict()
        ->assertJsonPath('error.code', 'INVALID_STATE');

    // 7. BR-CON-04 & T-09: Later changes recorded as append-only addenda -> 201
    $this->actingAs($assignedDoctorUser)
        ->postJson("/api/v1/consultations/{$consultationId}/addenda", [
            'content' => 'Patient called back with home evening BP reading of 142/90 mmHg; advised renal baseline labs.',
        ])
        ->assertCreated()
        ->assertJsonPath('data.consultation_id', $consultationId);

    $this->actingAs($assignedDoctorUser)
        ->getJson("/api/v1/consultations/{$consultationId}")
        ->assertOk()
        ->assertJsonCount(1, 'data.addenda');
});
