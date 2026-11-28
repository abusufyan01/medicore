<?php

declare(strict_types=1);

use App\Modules\Access\Models\Role;
use App\Modules\Auth\Models\User;
use App\Modules\Doctors\Models\Department;
use App\Modules\Doctors\Models\Doctor;
use App\Modules\Doctors\Models\Specialization;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function makeDoctorWithUser(string $license): Doctor
{
    $user = User::factory()->create();
    $user->roles()->attach(Role::where('name', 'doctor')->firstOrFail());

    $dept = Department::firstOrFail();
    $spec = Specialization::firstOrFail();

    return Doctor::create([
        'user_id' => $user->id,
        'department_id' => $dept->id,
        'specialization_id' => $spec->id,
        'license_number' => $license,
        'consultation_fee' => 1500.00,
        'slot_duration_minutes' => 15,
        'is_active' => true,
    ]);
}

it('validates schedule times and allows Doctor to edit only own schedule while Admin edits any', function () {
    $this->seed(DatabaseSeeder::class);

    $admin = User::where('email', config('hms.admin_email'))->firstOrFail();
    $doctorA = makeDoctorWithUser('PMDC-10001');
    $doctorB = makeDoctorWithUser('PMDC-10002');

    // Invalid end_time <= start_time -> 422
    $this->actingAs($doctorA->user)
        ->putJson("/api/v1/doctors/{$doctorA->id}/schedules", [
            'schedules' => [
                ['day_of_week' => 1, 'start_time' => '14:00', 'end_time' => '10:00'],
            ],
        ])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'VALIDATION_FAILED');

    // Doctor A cannot edit Doctor B's schedule -> 403
    $this->actingAs($doctorA->user)
        ->putJson("/api/v1/doctors/{$doctorB->id}/schedules", [
            'schedules' => [
                ['day_of_week' => 1, 'start_time' => '09:00', 'end_time' => '13:00'],
            ],
        ])
        ->assertForbidden();

    // Doctor A replaces own schedule -> 200
    $this->actingAs($doctorA->user)
        ->putJson("/api/v1/doctors/{$doctorA->id}/schedules", [
            'schedules' => [
                ['day_of_week' => 1, 'start_time' => '09:00', 'end_time' => '13:00'],
                ['day_of_week' => 1, 'start_time' => '17:00', 'end_time' => '20:00'],
            ],
        ])
        ->assertOk()
        ->assertJsonCount(2, 'data');

    // Admin can replace Doctor B's schedule -> 200
    $this->actingAs($admin)
        ->putJson("/api/v1/doctors/{$doctorB->id}/schedules", [
            'schedules' => [
                ['day_of_week' => 2, 'start_time' => '10:00', 'end_time' => '15:00'],
            ],
        ])
        ->assertOk()
        ->assertJsonCount(1, 'data');
});

it('creates, lists, and deletes doctor leaves returning affected_appointments stub', function () {
    $this->seed(DatabaseSeeder::class);

    $doctor = makeDoctorWithUser('PMDC-10003');

    $created = $this->actingAs($doctor->user)
        ->postJson("/api/v1/doctors/{$doctor->id}/leaves", [
            'start_date' => '2026-12-10',
            'end_date' => '2026-12-12',
            'reason' => 'Annual Medical Conference',
        ])
        ->assertCreated()
        ->assertJsonPath('data.affected_appointments', []);

    $leaveId = $created->json('data.leave.id');

    $this->actingAs($doctor->user)
        ->getJson("/api/v1/doctors/{$doctor->id}/leaves")
        ->assertOk()
        ->assertJsonCount(1, 'data');

    $this->actingAs($doctor->user)
        ->deleteJson("/api/v1/doctors/{$doctor->id}/leaves/{$leaveId}")
        ->assertNoContent();
});
