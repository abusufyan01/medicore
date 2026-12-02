<?php

declare(strict_types=1);

use App\Modules\Access\Models\Role;
use App\Modules\Appointments\Models\Appointment;
use App\Modules\Auth\Models\User;
use App\Modules\Consultations\Models\Consultation;
use App\Modules\Consultations\Models\Medicine;
use App\Modules\Doctors\Models\Department;
use App\Modules\Doctors\Models\Doctor;
use App\Modules\Doctors\Models\Specialization;
use App\Modules\Patients\Models\Patient;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function makeRxActor(string $role): User
{
    $user = User::factory()->create();
    $user->roles()->attach(Role::where('name', $role)->firstOrFail());

    return $user;
}

it('manages medicines CRUD (Admin), enforces BR-CON-05/06/07 allergy checks, cancels with reason, and prints PDF', function () {
    $this->seed(DatabaseSeeder::class);

    $admin = User::where('email', config('hms.admin_email'))->firstOrFail();
    $doctorUser = makeRxActor('doctor');
    $otherDoctorUser = makeRxActor('doctor');
    $patientUser = makeRxActor('patient');

    $department = Department::firstOrFail();
    $specialization = Specialization::firstOrFail();

    $assignedDoctor = Doctor::create([
        'user_id' => $doctorUser->id,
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
        'patient_number' => 'P-2026-008001',
        'user_id' => $patientUser->id,
        'name' => 'Sanaullah Khan',
        'phone' => '03002223344',
        'date_of_birth' => '1991-04-10',
        'gender' => 'male',
        'allergies' => 'Penicillin',
        'is_active' => true,
    ]);

    // 1. Admin creates a medicine; non-Admin blocked -> 403
    $this->actingAs($doctorUser)
        ->postJson('/api/v1/medicines', [
            'code' => 'MED-TEST-1',
            'name' => 'Test Med',
            'generic_name' => 'Test',
            'dosage_form' => 'tablet',
            'strength' => '100mg',
        ])
        ->assertForbidden();

    $this->actingAs($admin)
        ->postJson('/api/v1/medicines', [
            'code' => 'MED-AZIT-500',
            'name' => 'Zithromax 500mg',
            'generic_name' => 'Azithromycin',
            'drug_class' => 'Macrolide',
            'dosage_form' => 'tablet',
            'strength' => '500mg',
        ])
        ->assertCreated();

    // Doctor searches medicines catalogue -> 200
    $this->actingAs($doctorUser)
        ->getJson('/api/v1/medicines?q=Amoxil')
        ->assertOk()
        ->assertJsonPath('meta.total', 1);

    $amoxil = Medicine::where('code', 'MED-AMOX-500')->firstOrFail(); // drug_class = Penicillin
    $panadol = Medicine::where('code', 'MED-PARA-500')->firstOrFail();

    $apt = Appointment::create([
        'appointment_number' => 'APT-2026-008001',
        'patient_id' => $patient->id,
        'doctor_id' => $assignedDoctor->id,
        'department_id' => $department->id,
        'booked_by' => $admin->id,
        'appointment_date' => now()->format('Y-m-d'),
        'start_time' => '11:00:00',
        'end_time' => '11:30:00',
        'status' => Appointment::STATUS_IN_CONSULTATION,
        'is_active' => true,
        'consultation_fee_snapshot' => '2000.00',
    ]);

    $consultation = Consultation::create([
        'consultation_number' => 'CON-2026-008001',
        'appointment_id' => $apt->id,
        'patient_id' => $patient->id,
        'doctor_id' => $assignedDoctor->id,
        'department_id' => $department->id,
        'status' => Consultation::STATUS_IN_PROGRESS,
        'started_at' => now(),
    ]);

    // 2. BR-CON-05: Unassigned doctor cannot prescribe -> 403
    $this->actingAs($otherDoctorUser)
        ->postJson('/api/v1/prescriptions', [
            'consultation_id' => $consultation->id,
            'items' => [
                ['medicine_id' => $panadol->id, 'dosage' => '1 tab', 'frequency' => 'BD', 'duration_days' => 5, 'quantity' => 10],
            ],
        ])
        ->assertForbidden();

    // 3. BR-CON-07: Prescribing Penicillin-class Amoxil triggers allergy block -> 422
    $this->actingAs($doctorUser)
        ->postJson('/api/v1/prescriptions', [
            'consultation_id' => $consultation->id,
            'items' => [
                ['medicine_id' => $amoxil->id, 'dosage' => '1 cap', 'frequency' => 'TDS', 'duration_days' => 5, 'quantity' => 15],
            ],
        ])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'VALIDATION_FAILED')
        ->assertJsonStructure([
            'error' => [
                'fields' => ['allergy_warnings', 'allergy_override_reason'],
            ],
        ]);
    // 4. Doctor issues safe prescription with Panadol -> 201 Created
    $rxRes = $this->actingAs($doctorUser)
        ->postJson('/api/v1/prescriptions', [
            'consultation_id' => $consultation->id,
            'notes' => 'Hydrate well and rest',
            'items' => [
                ['medicine_id' => $panadol->id, 'dosage' => '1 tablet', 'frequency' => 'Every 6 hours', 'duration_days' => 3, 'quantity' => 12],
            ],
        ])
        ->assertCreated()
        ->assertJsonPath('data.status', 'issued');

    $rxId = (int) $rxRes->json('data.id');
    $rxNumber = (string) $rxRes->json('data.prescription_number');
    expect($rxNumber)->toStartWith('RX-');

    // 5. Print Prescription PDF -> 200 application/pdf
    $pdfRes = $this->actingAs($patientUser)
        ->get("/api/v1/prescriptions/{$rxId}/pdf")
        ->assertOk();

    expect($pdfRes->headers->get('content-type'))->toContain('application/pdf')
        ->and((string) $pdfRes->getContent())->toStartWith('%PDF-');

    // 6. Cancel prescription with reason -> 200
    $this->actingAs($doctorUser)
        ->postJson("/api/v1/prescriptions/{$rxId}/cancel", [
            'reason' => 'Patient already has paracetamol at home',
        ])
        ->assertOk()
        ->assertJsonPath('data.status', 'cancelled')
        ->assertJsonPath('data.cancellation_reason', 'Patient already has paracetamol at home');

    // 7. BR-CON-06: Cannot issue prescription once consultation is completed -> 409 INVALID_STATE
    $consultation->update(['status' => Consultation::STATUS_COMPLETED, 'completed_at' => now()]);

    $this->actingAs($doctorUser)
        ->postJson('/api/v1/prescriptions', [
            'consultation_id' => $consultation->id,
            'items' => [
                ['medicine_id' => $panadol->id, 'dosage' => '1 tablet', 'frequency' => 'BD', 'duration_days' => 3, 'quantity' => 6],
            ],
        ])
        ->assertConflict()
        ->assertJsonPath('error.code', 'INVALID_STATE');
});
