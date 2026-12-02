<?php

declare(strict_types=1);

use App\Modules\Access\Models\Role;
use App\Modules\Appointments\Models\Appointment;
use App\Modules\Auth\Models\User;
use App\Modules\Consultations\Models\Consultation;
use App\Modules\Consultations\Models\ConsultationDiagnosis;
use App\Modules\Consultations\Models\Diagnosis;
use App\Modules\Consultations\Models\MedicalRecord;
use App\Modules\Consultations\Models\Medicine;
use App\Modules\Consultations\Models\Prescription;
use App\Modules\Consultations\Models\PrescriptionItem;
use App\Modules\Doctors\Models\Department;
use App\Modules\Doctors\Models\Doctor;
use App\Modules\Doctors\Models\Specialization;
use App\Modules\Patients\Models\Patient;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function makeTimelineActor(string $role): User
{
    $user = User::factory()->create();
    $user->roles()->attach(Role::where('name', $role)->firstOrFail());

    return $user;
}

it('merges consultations, diagnoses, prescriptions, and medical records newest first with pagination and role scoping', function () {
    $this->seed(DatabaseSeeder::class);

    $admin = User::where('email', config('hms.admin_email'))->firstOrFail();
    $assignedDoctorUser = makeTimelineActor('doctor');
    $unrelatedDoctorUser = makeTimelineActor('doctor');
    $ownerPatientUser = makeTimelineActor('patient');
    $otherPatientUser = makeTimelineActor('patient');
    $receptionist = makeTimelineActor('receptionist');

    $department = Department::firstOrFail();
    $specialization = Specialization::firstOrFail();

    $doctor = Doctor::create([
        'doctor_number' => 'D-2026-001101',
        'user_id' => $assignedDoctorUser->id,
        'department_id' => $department->id,
        'specialization_id' => $specialization->id,
        'name' => 'Dr. Omer Farooq',
        'license_number' => 'PMC-77101',
        'consultation_fee' => 2500.00,
        'is_active' => true,
    ]);

    Doctor::create([
        'doctor_number' => 'D-2026-001102',
        'user_id' => $unrelatedDoctorUser->id,
        'department_id' => $department->id,
        'specialization_id' => $specialization->id,
        'name' => 'Dr. Saima Noor',
        'license_number' => 'PMC-77102',
        'consultation_fee' => 2500.00,
        'is_active' => true,
    ]);

    $patient = Patient::create([
        'patient_number' => 'P-2026-011001',
        'user_id' => $ownerPatientUser->id,
        'name' => 'Hamza Tariq',
        'phone' => '03008881100',
        'date_of_birth' => '1990-08-12',
        'gender' => 'male',
        'is_active' => true,
    ]);

    Patient::create([
        'patient_number' => 'P-2026-011002',
        'user_id' => $otherPatientUser->id,
        'name' => 'Kiran Shah',
        'phone' => '03008881101',
        'date_of_birth' => '1993-01-25',
        'gender' => 'female',
        'is_active' => true,
    ]);

    $apt = Appointment::create([
        'appointment_number' => 'APT-2026-011001',
        'patient_id' => $patient->id,
        'doctor_id' => $doctor->id,
        'department_id' => $department->id,
        'booked_by' => $admin->id,
        'appointment_date' => now()->format('Y-m-d'),
        'start_time' => '09:00:00',
        'end_time' => '09:30:00',
        'status' => Appointment::STATUS_COMPLETED,
        'is_active' => true,
        'consultation_fee_snapshot' => '2500.00',
    ]);

    // 1. Oldest event: Medical record 3 days ago
    MedicalRecord::create([
        'record_number' => 'MR-2026-011001',
        'patient_id' => $patient->id,
        'doctor_id' => $doctor->id,
        'category' => MedicalRecord::CATEGORY_IMMUNISATION,
        'title' => 'Tetanus Toxoid Booster',
        'recorded_date' => now()->subDays(3)->format('Y-m-d'),
    ]);

    // 2. Consultation 2 hours ago
    $consultation = Consultation::create([
        'consultation_number' => 'CON-2026-011001',
        'appointment_id' => $apt->id,
        'patient_id' => $patient->id,
        'doctor_id' => $doctor->id,
        'department_id' => $department->id,
        'status' => Consultation::STATUS_COMPLETED,
        'symptoms' => 'Sore throat and low-grade fever',
        'started_at' => now()->subHours(3),
        'completed_at' => now()->subHours(2),
    ]);

    // 3. Diagnosis 1 hour ago
    $diagnosis = Diagnosis::where('code', 'J06.9')->firstOrFail();
    $cd = ConsultationDiagnosis::create([
        'consultation_id' => $consultation->id,
        'diagnosis_id' => $diagnosis->id,
        'type' => 'primary',
    ]);
    ConsultationDiagnosis::whereKey($cd->id)->update(['created_at' => now()->subHour()]);

    // 4. Newest event: Prescription 10 minutes ago
    $medicine = Medicine::where('code', 'MED-PARA-500')->firstOrFail();
    $rx = Prescription::create([
        'prescription_number' => 'RX-2026-011001',
        'consultation_id' => $consultation->id,
        'patient_id' => $patient->id,
        'doctor_id' => $doctor->id,
        'status' => Prescription::STATUS_ISSUED,
        'issued_at' => now()->subMinutes(10),
    ]);
    PrescriptionItem::create([
        'prescription_id' => $rx->id,
        'medicine_id' => $medicine->id,
        'medicine_name_snapshot' => 'Panadol 500mg (tablet)',
        'dosage' => '1 tablet',
        'frequency' => 'TDS',
        'duration_days' => 3,
        'quantity' => 9,
        'route' => 'oral',
    ]);

    // Owner patient fetches paginated timeline (per_page=2) -> newest first: prescription, diagnosis
    $page1 = $this->actingAs($ownerPatientUser)
        ->getJson("/api/v1/patients/{$patient->id}/timeline?per_page=2&page=1")
        ->assertOk();

    expect($page1->json('meta.total'))->toBe(4)
        ->and($page1->json('meta.last_page'))->toBe(2)
        ->and(collect($page1->json('data'))->pluck('type')->all())->toBe(['prescription', 'diagnosis']);

    // Page 2 -> consultation, medical_record
    $page2 = $this->actingAs($ownerPatientUser)
        ->getJson("/api/v1/patients/{$patient->id}/timeline?per_page=2&page=2")
        ->assertOk();

    expect(collect($page2->json('data'))->pluck('type')->all())->toBe(['consultation', 'medical_record']);

    // Assigned doctor & Admin allowed -> 200
    $this->actingAs($assignedDoctorUser)
        ->getJson("/api/v1/patients/{$patient->id}/timeline?type=prescription")
        ->assertOk()
        ->assertJsonPath('meta.total', 1);

    $this->actingAs($admin)
        ->getJson("/api/v1/patients/{$patient->id}/timeline")
        ->assertOk();

    // Unrelated doctor (without break-glass), other patient, and receptionist are blocked -> 403
    $this->actingAs($unrelatedDoctorUser)
        ->getJson("/api/v1/patients/{$patient->id}/timeline")
        ->assertForbidden();

    $this->actingAs($otherPatientUser)
        ->getJson("/api/v1/patients/{$patient->id}/timeline")
        ->assertForbidden();

    $this->actingAs($receptionist)
        ->getJson("/api/v1/patients/{$patient->id}/timeline")
        ->assertForbidden();
});
