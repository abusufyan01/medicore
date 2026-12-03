<?php

declare(strict_types=1);

use App\Modules\Access\Models\Role;
use App\Modules\Auth\Models\User;
use App\Modules\Doctors\Models\Department;
use App\Modules\Doctors\Models\Doctor;
use App\Modules\Patients\Models\Patient;
use Database\Seeders\DatabaseSeeder;
use App\Modules\Doctors\Models\Specialization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

function makeDashActor(string $role): User
{
    $user = User::factory()->create();
    $roleModel = Role::firstOrCreate(['name' => $role], ['label' => ucfirst($role)]);

    $dashPerm = \App\Modules\Access\Models\Permission::where('name', 'dashboard.view')->first();
    if ($dashPerm !== null) {
        $roleModel->permissions()->syncWithoutDetaching([$dashPerm->id]);
    }

    $user->roles()->attach($roleModel);

    return $user;
}

it('returns strictly role-scoped dashboard widgets and executes bounded queries without N+1', function () {
    $this->seed(DatabaseSeeder::class);

    $admin = User::where('email', config('hms.admin_email'))->firstOrFail();
    $doctorUser = makeDashActor('doctor');
    $receptionist = makeDashActor('receptionist');
    $accountant = makeDashActor('accountant');
    $nurse = makeDashActor('nurse');
    $patientUser = makeDashActor('patient');

    $department = Department::firstOrFail();
    $specialization = \App\Modules\Doctors\Models\Specialization::firstOrFail();

    Doctor::create([
        'doctor_number' => 'D-2026-009501',
        'user_id' => $doctorUser->id,
        'department_id' => $department->id,
        'specialization_id' => $specialization->id,
        'name' => 'Dr. Tariq Mehmood',
        'license_number' => 'PMC-95001',
        'consultation_fee' => 2500.00,
        'is_active' => true,
    ]);

    Patient::create([
        'patient_number' => 'P-2026-095001',
        'user_id' => $patientUser->id,
        'name' => 'Sara Khan',
        'phone' => '03004445566',
        'date_of_birth' => '1992-07-14',
        'gender' => 'female',
        'is_active' => true,
    ]);

    // 1. Admin gets executive widgets only
    DB::enableQueryLog();
    $adminRes = $this->actingAs($admin)
        ->getJson('/api/v1/dashboard')
        ->assertOk()
        ->assertJsonPath('data.role', 'admin');
    $adminQueryCount = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($adminQueryCount)->toBeLessThanOrEqual(12)
        ->and(array_keys($adminRes->json('data.widgets')))
        ->toBe(['today_appointments', 'inpatient_occupancy', 'financial_snapshot', 'directory_counts', 'security_alerts']);

    // 2. Doctor gets clinical doctor widgets only (no hospital financial snapshot)
    $docRes = $this->actingAs($doctorUser)
        ->getJson('/api/v1/dashboard')
        ->assertOk()
        ->assertJsonPath('data.role', 'doctor');

    expect(array_keys($docRes->json('data.widgets')))
        ->toBe(['my_today_appointments', 'my_active_consultations', 'my_admitted_patients', 'my_prescriptions_today'])
        ->and($docRes->json('data.widgets'))->not->toHaveKey('financial_snapshot');

    // 3. Receptionist gets front-desk queue & bed availability only
    $recRes = $this->actingAs($receptionist)
        ->getJson('/api/v1/dashboard')
        ->assertOk()
        ->assertJsonPath('data.role', 'receptionist');

    expect(array_keys($recRes->json('data.widgets')))
        ->toBe(['front_desk_queue', 'bed_availability', 'registrations_today']);

    // 4. Accountant gets financial widgets only (zero clinical/patient widgets)
    $accRes = $this->actingAs($accountant)
        ->getJson('/api/v1/dashboard')
        ->assertOk()
        ->assertJsonPath('data.role', 'accountant');

    expect(array_keys($accRes->json('data.widgets')))
        ->toBe(['daily_collections', 'accounts_receivable'])
        ->and($accRes->json('data.widgets'))->not->toHaveKey('today_appointments');

    // 5. Nurse gets ward census only
    $nurseRes = $this->actingAs($nurse)
        ->getJson('/api/v1/dashboard')
        ->assertOk()
        ->assertJsonPath('data.role', 'nurse');

    expect(array_keys($nurseRes->json('data.widgets')))
        ->toBe(['ward_census', 'wards']);

    // 6. Patient gets personal portal widgets only
    $patRes = $this->actingAs($patientUser)
        ->getJson('/api/v1/dashboard')
        ->assertOk()
        ->assertJsonPath('data.role', 'patient');

    expect(array_keys($patRes->json('data.widgets')))
        ->toBe(['upcoming_appointments_count', 'prescriptions_count', 'unpaid_balance', 'unread_notifications']);
});
