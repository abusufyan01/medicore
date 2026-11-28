<?php

declare(strict_types=1);

use App\Modules\Access\Models\Role;
use App\Modules\Auth\Models\User;
use App\Modules\Doctors\Models\Department;
use App\Modules\Doctors\Models\Specialization;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('runs full Phase 3 QA across permissions, schedules, leaves, and slot boundaries', function () {
    $this->seed(DatabaseSeeder::class);

    $admin = User::where('email', config('hms.admin_email'))->firstOrFail();

    $receptionist = User::factory()->create();
    $receptionist->roles()->attach(Role::where('name', 'receptionist')->firstOrFail());

    $cardiology = Department::where('code', 'CARD')->firstOrFail();
    $pediatrics = Department::where('code', 'PEDI')->firstOrFail();
    $cardioSpec = Specialization::where('department_id', $cardiology->id)->firstOrFail();
    $pediaSpec = Specialization::where('department_id', $pediatrics->id)->firstOrFail();

    // 1. Mismatched department and specialization -> 422
    $this->actingAs($admin)
        ->postJson('/api/v1/doctors', [
            'name' => 'Dr. Mismatch Test',
            'email' => 'mismatch@hospital.local',
            'phone' => '03001112233',
            'department_id' => $cardiology->id,
            'specialization_id' => $pediaSpec->id,
            'license_number' => 'PMDC-MIS-01',
            'consultation_fee' => 2000,
            'slot_duration_minutes' => 20,
        ])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'VALIDATION_FAILED')
        ->assertJsonStructure(['error' => ['fields' => ['specialization_id']]]);

    // 2. Receptionist cannot create doctor -> 403
    $doctorPayload = [
        'name' => 'Dr. Ayesha Tariq',
        'email' => 'ayesha.cardio@hospital.local',
        'phone' => '03007771122',
        'department_id' => $cardiology->id,
        'specialization_id' => $cardioSpec->id,
        'license_number' => 'PMDC-QA-2026',
        'qualification' => 'MBBS, FCPS',
        'experience_years' => 8,
        'consultation_fee' => 2500.00,
        'slot_duration_minutes' => 20,
    ];

    $this->actingAs($receptionist)
        ->postJson('/api/v1/doctors', $doctorPayload)
        ->assertForbidden();

    // 3. Admin creates doctor -> 201; Receptionist can view -> 200
    $created = $this->actingAs($admin)
        ->postJson('/api/v1/doctors', $doctorPayload)
        ->assertCreated();

    $doctorId = (int) $created->json('data.id');
    $doctorUser = User::where('email', 'ayesha.cardio@hospital.local')->firstOrFail();

    $this->actingAs($receptionist)
        ->getJson("/api/v1/doctors/{$doctorId}")
        ->assertOk()
        ->assertJsonPath('data.license_number', 'PMDC-QA-2026');

    // 4. Doctor sets weekly schedule with boundary remainder (09:00-09:50 with 20m slots = 2 slots)
    $targetMonday = CarbonImmutable::now()->next('Monday');

    $this->actingAs($doctorUser)
        ->putJson("/api/v1/doctors/{$doctorId}/schedules", [
            'schedules' => [
                [
                    'day_of_week' => $targetMonday->dayOfWeek,
                    'start_time' => '09:00',
                    'end_time' => '09:50',
                ],
            ],
        ])
        ->assertOk()
        ->assertJsonCount(1, 'data');

    // 5. Available slots before leave -> 2 slots (09:00-09:20, 09:20-09:40)
    $dateStr = $targetMonday->format('Y-m-d');

    $this->actingAs($receptionist)
        ->getJson("/api/v1/doctors/{$doctorId}/available-slots?date={$dateStr}")
        ->assertOk()
        ->assertJsonCount(2, 'data.slots')
        ->assertJsonPath('data.slots.1.end_time', '09:40');

    // 6. Add full-day leave on that Monday -> slots become []
    $this->actingAs($doctorUser)
        ->postJson("/api/v1/doctors/{$doctorId}/leaves", [
            'start_date' => $dateStr,
            'end_date' => $dateStr,
            'reason' => 'Conference',
        ])
        ->assertCreated()
        ->assertJsonPath('data.affected_appointments', []);

    $this->actingAs($receptionist)
        ->getJson("/api/v1/doctors/{$doctorId}/available-slots?date={$dateStr}")
        ->assertOk()
        ->assertJsonCount(0, 'data.slots');
});
