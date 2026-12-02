<?php

declare(strict_types=1);

use App\Modules\Access\Events\BreakGlassAccessed;
use App\Modules\Access\Models\Role;
use App\Modules\Appointments\Models\Appointment;
use App\Modules\Auth\Models\User;
use App\Modules\Consultations\Models\Consultation;
use App\Modules\Consultations\Models\MedicalRecord;
use App\Modules\Doctors\Models\Department;
use App\Modules\Doctors\Models\Doctor;
use App\Modules\Doctors\Models\Specialization;
use App\Modules\Patients\Models\Patient;
// use App\Modules\Patients\Models\PatientAllergy;
use App\Shared\Audit\AuditLog;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;

uses(RefreshDatabase::class);

function makeAuditActor(string $role): User
{
    $user = User::factory()->create();
    $user->roles()->attach(Role::where('name', $role)->firstOrFail());

    return $user;
}

it('enforces AR-02 care relationships, AR-03 break-glass auditing, AR-06 field hiding, and viewed audit logs', function () {
    $this->seed(DatabaseSeeder::class);
    Event::fake([BreakGlassAccessed::class]);

    $admin = User::where('email', config('hms.admin_email'))->firstOrFail();
    $assignedDoctorUser = makeAuditActor('doctor');
    $unrelatedDoctorUser = makeAuditActor('doctor');
    $receptionist = makeAuditActor('receptionist');
    $accountant = makeAuditActor('accountant');

    $department = Department::firstOrFail();
    $specialization = Specialization::firstOrFail();

    $assignedDoctor = Doctor::create([
        'user_id' => $assignedDoctorUser->id,
        'department_id' => $department->id,
        'specialization_id' => $specialization->id,
        'license_number' => 'PMC-11001',
        'consultation_fee' => 2500.00,
        'is_active' => true,
    ]);

    Doctor::create([
        'user_id' => $unrelatedDoctorUser->id,
        'department_id' => $department->id,
        'specialization_id' => $specialization->id,
        'license_number' => 'PMC-11002',
        'consultation_fee' => 2500.00,
        'is_active' => true,
    ]);

    $patient = Patient::create([
        'patient_number' => 'P-2026-010001',
        'name' => 'Zainab Bibi',
        'phone' => '03009991100',
        'date_of_birth' => '1985-03-19',
        'gender' => 'female',
        'blood_group' => 'O+',
        'is_active' => true,
    ]);

    $apt = Appointment::create([
        'appointment_number' => 'APT-2026-010001',
        'patient_id' => $patient->id,
        'doctor_id' => $assignedDoctor->id,
        'department_id' => $department->id,
        'booked_by' => $admin->id,
        'appointment_date' => now()->format('Y-m-d'),
        'start_time' => '09:00:00',
        'end_time' => '09:30:00',
        'status' => Appointment::STATUS_COMPLETED,
        'is_active' => true,
        'consultation_fee_snapshot' => '2500.00',
    ]);

    $consultation = Consultation::create([
        'consultation_number' => 'CON-2026-010001',
        'appointment_id' => $apt->id,
        'patient_id' => $patient->id,
        'doctor_id' => $assignedDoctor->id,
        'department_id' => $department->id,
        'status' => Consultation::STATUS_COMPLETED,
        'symptoms' => 'Chest tightness',
        'started_at' => now()->subHour(),
        'completed_at' => now(),
    ]);

    $record = MedicalRecord::create([
        'record_number' => 'MR-2026-010001',
        'patient_id' => $patient->id,
        'doctor_id' => $assignedDoctor->id,
        'consultation_id' => $consultation->id,
        'category' => MedicalRecord::CATEGORY_CHRONIC_CONDITION,
        'title' => 'Asthma',
        'severity' => 'moderate',
    ]);

    // 1. AR-02: Assigned doctor reads patient, consultation, and medical record -> 200 + audit logs created
    $this->actingAs($assignedDoctorUser)
        ->getJson("/api/v1/patients/{$patient->id}")
        ->assertOk()
        ->assertJsonPath('data.blood_group', 'O+');

    $this->actingAs($assignedDoctorUser)
        ->getJson("/api/v1/consultations/{$consultation->id}")
        ->assertOk();

    $this->actingAs($assignedDoctorUser)
        ->getJson("/api/v1/medical-records/{$record->id}")
        ->assertOk();

    expect(AuditLog::where('user_id', $assignedDoctorUser->id)->where('event', 'patient.viewed')->exists())->toBeTrue()
        ->and(AuditLog::where('user_id', $assignedDoctorUser->id)->where('event', 'consultation.viewed')->exists())->toBeTrue()
        ->and(AuditLog::where('user_id', $assignedDoctorUser->id)->where('event', 'medical_record.viewed')->exists())->toBeTrue();

    // 2. AR-02: Unrelated doctor without X-Access-Reason is blocked -> 403
    $this->actingAs($unrelatedDoctorUser)
        ->getJson("/api/v1/patients/{$patient->id}")
        ->assertForbidden();

    $this->actingAs($unrelatedDoctorUser)
        ->getJson("/api/v1/medical-records/{$record->id}")
        ->assertForbidden();

    // 3. AR-03: Unrelated doctor with valid X-Access-Reason break-glass header gains emergency read access + flagged audit log
    $this->actingAs($unrelatedDoctorUser)
        ->withHeader('X-Access-Reason', 'Emergency ER triage - unconscious patient brought to casualty ward')
        ->getJson("/api/v1/medical-records/{$record->id}")
        ->assertOk()
        ->assertJsonPath('data.title', 'Asthma');

    $breakGlassLog = AuditLog::where('user_id', $unrelatedDoctorUser->id)
        ->where('is_break_glass', true)
        ->latest('id')
        ->first();

    expect($breakGlassLog)->not->toBeNull()
        ->and($breakGlassLog?->event)->toBe('medical_record.viewed.break_glass')
        ->and($breakGlassLog?->access_reason)->toContain('Emergency ER triage');

    Event::assertDispatched(BreakGlassAccessed::class);

    // 4. AR-06: Receptionist & Accountant see administrative patient record with clinical fields hidden
    $recRes = $this->actingAs($receptionist)
        ->getJson("/api/v1/patients/{$patient->id}")
        ->assertOk()
        ->assertJsonPath('data.name', 'Zainab Bibi');

    expect($recRes->json('data'))->not->toHaveKey('blood_group')
        ->and($recRes->json('data'))->not->toHaveKey('allergies');

    $accRes = $this->actingAs($accountant)
        ->getJson("/api/v1/patients/{$patient->id}")
        ->assertOk();

    expect($accRes->json('data'))->not->toHaveKey('blood_group')
        ->and($accRes->json('data'))->not->toHaveKey('allergies');
});
