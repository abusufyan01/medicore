<?php

declare(strict_types=1);

use App\Modules\Access\Models\Role;
use App\Modules\Appointments\Models\Appointment;
use App\Modules\Auth\Models\User;
use App\Modules\Consultations\Models\MedicalRecordAttachment;
use App\Modules\Doctors\Models\Department;
use App\Modules\Doctors\Models\Doctor;
use App\Modules\Doctors\Models\Specialization;
use App\Modules\Patients\Models\Patient;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

function makeMrActor(string $role): User
{
    $user = User::factory()->create();
    $user->roles()->attach(Role::where('name', $role)->firstOrFail());

    return $user;
}

it('creates and updates medical records by assigned doctor, stores private attachments with random names, and restricts read/download to owner patient & assigned doctor', function () {
    Storage::fake('local');
    $this->seed(DatabaseSeeder::class);

    $admin = User::where('email', config('hms.admin_email'))->firstOrFail();
    $assignedDoctorUser = makeMrActor('doctor');
    $unassignedDoctorUser = makeMrActor('doctor');
    $ownerPatientUser = makeMrActor('patient');
    $otherPatientUser = makeMrActor('patient');

    $department = Department::firstOrFail();
    $specialization = Specialization::firstOrFail();

    $assignedDoctor = Doctor::create([
        'doctor_number' => 'D-2026-000901',
        'user_id' => $assignedDoctorUser->id,
        'department_id' => $department->id,
        'specialization_id' => $specialization->id,
        'name' => 'Dr. Bilal Siddiqui',
        'license_number' => 'PMC-22901',
        'consultation_fee' => 2000.00,
        'is_active' => true,
    ]);

    Doctor::create([
        'doctor_number' => 'D-2026-000902',
        'user_id' => $unassignedDoctorUser->id,
        'department_id' => $department->id,
        'specialization_id' => $specialization->id,
        'name' => 'Dr. Hina Malik',
        'license_number' => 'PMC-22902',
        'consultation_fee' => 2000.00,
        'is_active' => true,
    ]);

    $ownerPatient = Patient::create([
        'patient_number' => 'P-2026-009001',
        'user_id' => $ownerPatientUser->id,
        'name' => 'Ahsan Farooq',
        'phone' => '03001112233',
        'date_of_birth' => '1989-02-20',
        'gender' => 'male',
        'is_active' => true,
    ]);

    Patient::create([
        'patient_number' => 'P-2026-009002',
        'user_id' => $otherPatientUser->id,
        'name' => 'Nadia Tariq',
        'phone' => '03001112244',
        'date_of_birth' => '1994-05-12',
        'gender' => 'female',
        'is_active' => true,
    ]);

    // Assign doctor to ownerPatient via an appointment
    Appointment::create([
        'appointment_number' => 'APT-2026-009001',
        'patient_id' => $ownerPatient->id,
        'doctor_id' => $assignedDoctor->id,
        'department_id' => $department->id,
        'booked_by' => $admin->id,
        'appointment_date' => now()->format('Y-m-d'),
        'start_time' => '10:00:00',
        'end_time' => '10:30:00',
        'status' => Appointment::STATUS_COMPLETED,
        'is_active' => true,
        'consultation_fee_snapshot' => '2000.00',
    ]);

    // 1. Unassigned doctor cannot create medical record -> 403
    $this->actingAs($unassignedDoctorUser)
        ->postJson('/api/v1/medical-records', [
            'patient_id' => $ownerPatient->id,
            'category' => 'note',
            'title' => 'Unauthorized note',
        ])
        ->assertForbidden();

    // 2. Invalid attachment MIME type (.exe) or >10MB rejected -> 422
    $badExe = UploadedFile::fake()->create('malware.exe', 100, 'application/x-msdownload');
    $this->actingAs($assignedDoctorUser)
        ->post('/api/v1/medical-records', [
            'patient_id' => $ownerPatient->id,
            'category' => 'surgery',
            'title' => 'Appendectomy',
            'attachments' => [$badExe],
        ], ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'VALIDATION_FAILED')
        ->assertJsonStructure(['error' => ['fields' => ['attachments.0']]]);

    // 3. Assigned doctor creates surgery medical record with valid private PDF attachment -> 201
    $validPdf = UploadedFile::fake()->create('discharge-summary.pdf', 512, 'application/pdf');
    $createRes = $this->actingAs($assignedDoctorUser)
        ->post('/api/v1/medical-records', [
            'patient_id' => $ownerPatient->id,
            'category' => 'surgery',
            'title' => 'Laparoscopic Appendectomy',
            'description' => 'Uncomplicated recovery post-op',
            'recorded_date' => '2024-08-15',
            'attachments' => [$validPdf],
        ], ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('data.category', 'surgery');

    $recordId = (int) $createRes->json('data.id');
    $attachmentId = (int) $createRes->json('data.attachments.0.id');

    $attachment = MedicalRecordAttachment::findOrFail($attachmentId);
    expect($attachment->disk)->toBe('local')
        ->and($attachment->storage_path)->not->toContain('discharge-summary.pdf')
        ->and($attachment->storage_path)->toEndWith('.pdf');
    Storage::disk('local')->assertExists($attachment->storage_path);

    // 4. Assigned doctor updates the record -> 200
    $this->actingAs($assignedDoctorUser)
        ->patchJson("/api/v1/medical-records/{$recordId}", [
            'severity' => 'resolved',
        ])
        ->assertOk()
        ->assertJsonPath('data.severity', 'resolved');

    // 5. Owner patient reads record & downloads attachment -> 200
    $this->actingAs($ownerPatientUser)
        ->getJson("/api/v1/medical-records/{$recordId}")
        ->assertOk()
        ->assertJsonPath('data.title', 'Laparoscopic Appendectomy');

    $this->actingAs($ownerPatientUser)
        ->get("/api/v1/medical-records/{$recordId}/attachments/{$attachmentId}/download")
        ->assertOk();

    // 6. Other patient & unassigned doctor are blocked from reading or downloading -> 403
    $this->actingAs($otherPatientUser)
        ->getJson("/api/v1/medical-records/{$recordId}")
        ->assertForbidden();

    $this->actingAs($otherPatientUser)
        ->get("/api/v1/medical-records/{$recordId}/attachments/{$attachmentId}/download")
        ->assertForbidden();

    $this->actingAs($unassignedDoctorUser)
        ->get("/api/v1/medical-records/{$recordId}/attachments/{$attachmentId}/download")
        ->assertForbidden();
});
