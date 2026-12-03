<?php

declare(strict_types=1);

use App\Modules\Access\Models\Role;
use App\Modules\Admissions\Models\Admission;
use App\Modules\Admissions\Models\Bed;
use App\Modules\Admissions\Models\Ward;
use App\Modules\Auth\Models\User;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Doctors\Models\Department;
use App\Modules\Doctors\Models\Doctor;
use App\Modules\Doctors\Models\Specialization;
use App\Modules\Patients\Models\Patient;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function makeDischargeActor(string $role): User
{
    $user = User::factory()->create();
    $user->roles()->attach(Role::where('name', $role)->firstOrFail());

    return $user;
}

it('calculates rounded-up bed charges, blocks discharge on unpaid balance unless Admin overrides with reason, and frees the bed', function () {
    $this->seed(DatabaseSeeder::class);

    $admin = User::where('email', config('hms.admin_email'))->firstOrFail();
    $doctorUser = makeDischargeActor('doctor');
    $department = Department::firstOrFail();
    $specialization = Specialization::firstOrFail();

    $doctor = Doctor::create([
        'doctor_number' => 'D-2026-001301',
        'user_id' => $doctorUser->id,
        'department_id' => $department->id,
        'specialization_id' => $specialization->id,
        'name' => 'Dr. Asim Raza',
        'license_number' => 'PMC-99301',
        'consultation_fee' => 2500.00,
        'is_active' => true,
    ]);

    $patient = Patient::create([
        'patient_number' => 'P-2026-013001',
        'name' => 'Imran Qureshi',
        'phone' => '03006661100',
        'date_of_birth' => '1983-11-05',
        'gender' => 'male',
        'is_active' => true,
    ]);

    // General Ward A daily_rate = 3500.00
    $ward = Ward::where('code', 'WARD-GEN-A')->firstOrFail();
    $bed = Bed::where('ward_id', $ward->id)->orderBy('id')->firstOrFail();
    $bed->update(['status' => Bed::STATUS_OCCUPIED]);

    // Admitted 26 hours ago -> ceil(26 / 24) = 2 billable days -> 2 * 3500 = 7000.00
    $admittedAt = now()->subHours(26);

    $admission = Admission::create([
        'admission_number' => 'ADM-2026-013001',
        'patient_id' => $patient->id,
        'admitting_doctor_id' => $doctor->id,
        'department_id' => $department->id,
        'ward_id' => $ward->id,
        'bed_id' => $bed->id,
        'admitted_by' => $admin->id,
        'status' => Admission::STATUS_ADMITTED,
        'active_bed_key' => $bed->id,
        'active_patient_key' => $patient->id,
        'admitted_at' => $admittedAt,
        'admission_reason' => 'Severe dehydration and gastroenteritis',
    ]);

    // 1. Discharge time before admitted_at is rejected -> 422
    $this->actingAs($doctorUser)
        ->postJson("/api/v1/admissions/{$admission->id}/discharge", [
            'discharge_diagnosis' => 'Resolved acute gastroenteritis',
            'discharge_condition' => 'recovered',
            'discharge_summary' => 'Rehydrated with IV fluids; tolerating oral intake.',
            'discharged_at' => $admittedAt->copy()->subHour()->toIso8601String(),
        ])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'VALIDATION_FAILED')
        ->assertJsonStructure(['error' => ['fields' => ['discharged_at']]]);

    // 2. Doctor attempts discharge -> bed charge invoice (7000.00) generated, blocked by clearance rule (409)
    $this->actingAs($doctorUser)
        ->postJson("/api/v1/admissions/{$admission->id}/discharge", [
            'discharge_diagnosis' => 'Resolved acute gastroenteritis',
            'discharge_condition' => 'recovered',
            'discharge_summary' => 'Rehydrated with IV fluids; tolerating oral intake.',
            'discharge_instructions' => 'ORS after loose stools; follow up in 5 days.',
        ])
        ->assertConflict();

    $invoice = Invoice::where('admission_id', $admission->id)->firstOrFail();
    expect((string) $invoice->total)->toBe('7000.00')
        ->and($invoice->balanceDue())->toBe('7000.00')
        ->and($bed->fresh()?->status)->toBe(Bed::STATUS_OCCUPIED);

    // 3. Admin overrides clearance with reason -> 200 OK, bed freed, active keys cleared
    $dischargeRes = $this->actingAs($admin)
        ->postJson("/api/v1/admissions/{$admission->id}/discharge", [
            'discharge_diagnosis' => 'Resolved acute gastroenteritis',
            'discharge_condition' => 'recovered',
            'discharge_summary' => 'Rehydrated with IV fluids; tolerating oral intake.',
            'discharge_instructions' => 'ORS after loose stools; follow up in 5 days.',
            'override_clearance' => true,
            'clearance_override_reason' => 'Corporate credit guarantee approved by Finance Director',
        ])
        ->assertOk()
        ->assertJsonPath('data.status', 'discharged')
        ->assertJsonPath('data.discharge_condition', 'recovered')
        ->assertJsonPath('data.clearance_override_reason', 'Corporate credit guarantee approved by Finance Director');

    $freshAdmission = $admission->fresh();
    expect($freshAdmission?->active_bed_key)->toBeNull()
        ->and($freshAdmission?->active_patient_key)->toBeNull()
        ->and($bed->fresh()?->status)->toBe(Bed::STATUS_AVAILABLE);
});
