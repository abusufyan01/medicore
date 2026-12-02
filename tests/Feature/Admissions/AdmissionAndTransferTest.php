<?php

declare(strict_types=1);

use App\Modules\Access\Models\Role;
use App\Modules\Admissions\Models\Bed;
use App\Modules\Admissions\Models\Ward;
use App\Modules\Auth\Models\User;
use App\Modules\Doctors\Models\Department;
use App\Modules\Doctors\Models\Doctor;
use App\Modules\Patients\Models\Patient;
use App\Modules\Doctors\Models\Specialization;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function makeAdmissionActor(string $role): User
{
    $user = User::factory()->create();
    $user->roles()->attach(Role::where('name', $role)->firstOrFail());

    return $user;
}

it('admits patients with ADM numbers, enforces BED_OCCUPIED and PATIENT_ALREADY_ADMITTED, transfers beds, and enforces policies', function () {
    $this->seed(DatabaseSeeder::class);

    $admin = User::where('email', config('hms.admin_email'))->firstOrFail();
    $receptionist = makeAdmissionActor('receptionist');
    $assignedDoctorUser = makeAdmissionActor('doctor');
    $otherDoctorUser = makeAdmissionActor('doctor');

    $department = Department::firstOrFail();
    $specialization = Specialization::firstOrFail();

    $doctor = Doctor::create([
        'doctor_number' => 'D-2026-001201',
        'user_id' => $assignedDoctorUser->id,
        'department_id' => $department->id,
        'specialization_id' => $specialization->id,
        'name' => 'Dr. Junaid Akram',
        'license_number' => 'PMC-88201',
        'consultation_fee' => 2500.00,
        'is_active' => true,
    ]);

    Doctor::create([
        'doctor_number' => 'D-2026-001202',
        'user_id' => $otherDoctorUser->id,
        'department_id' => $department->id,
        'specialization_id' => $specialization->id,
        'name' => 'Dr. Rabia Hassan',
        'license_number' => 'PMC-88202',
        'consultation_fee' => 2500.00,
        'is_active' => true,
    ]);

    $patient1 = Patient::create([
        'patient_number' => 'P-2026-012001',
        'name' => 'Tariq Jamil',
        'phone' => '03007771100',
        'date_of_birth' => '1980-06-15',
        'gender' => 'male',
        'is_active' => true,
    ]);

    $patient2 = Patient::create([
        'patient_number' => 'P-2026-012002',
        'name' => 'Sadia Anwar',
        'phone' => '03007771101',
        'date_of_birth' => '1987-09-22',
        'gender' => 'female',
        'is_active' => true,
    ]);

    $genWard = Ward::where('code', 'WARD-GEN-A')->firstOrFail();
    $icuWard = Ward::where('code', 'WARD-ICU-01')->firstOrFail();

    $bed1 = Bed::where('ward_id', $genWard->id)->orderBy('id')->firstOrFail();
    $bed2 = Bed::where('ward_id', $genWard->id)->orderBy('id')->skip(1)->firstOrFail();
    $icuBed = Bed::where('ward_id', $icuWard->id)->orderBy('id')->firstOrFail();

    // 1. Doctor cannot create an admission (receptionist & Admin only) -> 403
    $this->actingAs($assignedDoctorUser)
        ->postJson('/api/v1/admissions', [
            'patient_id' => $patient1->id,
            'admitting_doctor_id' => $doctor->id,
            'bed_id' => $bed1->id,
            'admission_reason' => 'Acute pneumonia',
        ])
        ->assertForbidden();

    // 2. Receptionist admits patient1 into bed1 -> 201 Created, ADM- number, bed1 becomes occupied
    $admRes = $this->actingAs($receptionist)
        ->postJson('/api/v1/admissions', [
            'patient_id' => $patient1->id,
            'admitting_doctor_id' => $doctor->id,
            'bed_id' => $bed1->id,
            'admission_reason' => 'Acute pneumonia requiring IV antibiotics',
            'diagnosis_on_admission' => 'Community-acquired pneumonia',
        ])
        ->assertCreated()
        ->assertJsonPath('data.status', 'admitted')
        ->assertJsonPath('data.bed.status', 'occupied');

    $admId = (int) $admRes->json('data.id');
    expect((string) $admRes->json('data.admission_number'))->toStartWith('ADM-')
        ->and($bed1->fresh()?->status)->toBe(Bed::STATUS_OCCUPIED);

    // 3. Admitting patient2 into already occupied bed1 -> 409 BED_OCCUPIED
    $this->actingAs($receptionist)
        ->postJson('/api/v1/admissions', [
            'patient_id' => $patient2->id,
            'admitting_doctor_id' => $doctor->id,
            'bed_id' => $bed1->id,
            'admission_reason' => 'Observation',
        ])
        ->assertConflict()
        ->assertJsonPath('error.code', 'BED_OCCUPIED');

    // 4. Admitting patient1 again into free bed2 -> 409 PATIENT_ALREADY_ADMITTED
    $this->actingAs($admin)
        ->postJson('/api/v1/admissions', [
            'patient_id' => $patient1->id,
            'admitting_doctor_id' => $doctor->id,
            'bed_id' => $bed2->id,
            'admission_reason' => 'Duplicate admission attempt',
        ])
        ->assertConflict()
        ->assertJsonPath('error.code', 'PATIENT_ALREADY_ADMITTED');

    // 5. Unassigned doctor and receptionist cannot update or transfer -> 403
    $this->actingAs($otherDoctorUser)
        ->patchJson("/api/v1/admissions/{$admId}", ['notes' => 'Unauthorized edit'])
        ->assertForbidden();

    $this->actingAs($receptionist)
        ->postJson("/api/v1/admissions/{$admId}/transfer", [
            'to_bed_id' => $icuBed->id,
            'reason' => 'Receptionist transfer attempt',
        ])
        ->assertForbidden();

    // 6. Assigned admitting doctor updates clinical notes and transfers patient1 to ICU bed -> 200
    $this->actingAs($assignedDoctorUser)
        ->patchJson("/api/v1/admissions/{$admId}", [
            'notes' => 'Started ceftriaxone 1g IV BD',
        ])
        ->assertOk()
        ->assertJsonPath('data.notes', 'Started ceftriaxone 1g IV BD');

    $transferRes = $this->actingAs($assignedDoctorUser)
        ->postJson("/api/v1/admissions/{$admId}/transfer", [
            'to_bed_id' => $icuBed->id,
            'reason' => 'Hypoxia requiring continuous ICU monitoring',
        ])
        ->assertOk()
        ->assertJsonPath('data.ward.code', 'WARD-ICU-01')
        ->assertJsonPath('data.bed.id', $icuBed->id)
        ->assertJsonPath('data.transfers.0.from_bed.id', $bed1->id)
        ->assertJsonPath('data.transfers.0.to_bed.id', $icuBed->id);

    expect($bed1->fresh()?->status)->toBe(Bed::STATUS_AVAILABLE)
        ->and($icuBed->fresh()?->status)->toBe(Bed::STATUS_OCCUPIED);
});
