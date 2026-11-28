<?php

declare(strict_types=1);

use App\Modules\Access\Models\Role;
use App\Modules\Auth\Models\User;
use App\Modules\Doctors\Models\Department;
use App\Modules\Doctors\Models\Doctor;
use App\Modules\Doctors\Models\DoctorSchedule;
use App\Modules\Doctors\Models\Specialization;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('exposes GET /api/v1/doctors/{id}/available-slots with date validation', function () {
    $this->seed(DatabaseSeeder::class);

    $patient = User::factory()->create();
    $patient->roles()->attach(Role::where('name', 'patient')->firstOrFail());

    $doctorUser = User::factory()->create();
    $doctorUser->roles()->attach(Role::where('name', 'doctor')->firstOrFail());

    $doctor = Doctor::create([
        'user_id' => $doctorUser->id,
        'department_id' => Department::firstOrFail()->id,
        'specialization_id' => Specialization::firstOrFail()->id,
        'license_number' => 'PMDC-API-777',
        'consultation_fee' => 1500.00,
        'slot_duration_minutes' => 30,
        'is_active' => true,
    ]);

    $nextMonday = now()->next('Monday');

    DoctorSchedule::create([
        'doctor_id' => $doctor->id,
        'day_of_week' => $nextMonday->dayOfWeek,
        'start_time' => '09:00:00',
        'end_time' => '10:30:00',
        'is_active' => true,
    ]);

    // Missing or invalid date -> 422
    $this->actingAs($patient)
        ->getJson("/api/v1/doctors/{$doctor->id}/available-slots")
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'VALIDATION_FAILED');

    // Valid future Monday -> 200 with 3 slots
    $this->actingAs($patient)
        ->getJson("/api/v1/doctors/{$doctor->id}/available-slots?date={$nextMonday->format('Y-m-d')}")
        ->assertOk()
        ->assertJsonCount(3, 'data.slots')
        ->assertJsonPath('data.slots.0.start_time', '09:00');
});
