<?php

declare(strict_types=1);

use App\Modules\Access\Models\Role;
use App\Modules\Auth\Models\User;
use App\Modules\Doctors\Models\Department;
use App\Modules\Doctors\Models\Doctor;
use App\Modules\Doctors\Models\DoctorLeave;
use App\Modules\Doctors\Models\DoctorSchedule;
use App\Modules\Doctors\Models\Specialization;
use App\Modules\Doctors\Services\AvailableSlotService;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function createScheduledDoctor(int $defaultSlotMinutes = 15): Doctor
{
    $user = User::factory()->create();
    $user->roles()->attach(Role::where('name', 'doctor')->firstOrFail());

    $dept = Department::firstOrFail();
    $spec = Specialization::firstOrFail();

    return Doctor::create([
        'user_id' => $user->id,
        'department_id' => $dept->id,
        'specialization_id' => $spec->id,
        'license_number' => 'PMDC-SLOT-'.$user->id,
        'consultation_fee' => 2000.00,
        'slot_duration_minutes' => $defaultSlotMinutes,
        'is_active' => true,
    ]);
}

it('respects shift boundaries and drops leftover minutes shorter than slot length', function () {
    $this->seed(DatabaseSeeder::class);

    $doctor = createScheduledDoctor(20);
    $monday = CarbonImmutable::parse('2026-12-07'); // Monday (day_of_week = 1)
    $now = CarbonImmutable::parse('2026-12-06 08:00:00');

    // 09:00 to 09:50 with 20-minute slots -> 09:00-09:20, 09:20-09:40 (10 mins left over ignored)
    DoctorSchedule::create([
        'doctor_id' => $doctor->id,
        'day_of_week' => $monday->dayOfWeek,
        'start_time' => '09:00:00',
        'end_time' => '09:50:00',
        'is_active' => true,
    ]);

    $slots = app(AvailableSlotService::class)->forDate($doctor, '2026-12-07', $now);

    expect($slots)->toHaveCount(2)
        ->and($slots[0]['start_time'])->toBe('09:00')
        ->and($slots[0]['end_time'])->toBe('09:20')
        ->and($slots[1]['start_time'])->toBe('09:20')
        ->and($slots[1]['end_time'])->toBe('09:40');
});

it('returns empty on full-day leave and excludes overlapping slots on partial-day leave', function () {
    $this->seed(DatabaseSeeder::class);

    $doctor = createScheduledDoctor(30);
    $monday = CarbonImmutable::parse('2026-12-07');
    $now = CarbonImmutable::parse('2026-12-01 08:00:00');

    DoctorSchedule::create([
        'doctor_id' => $doctor->id,
        'day_of_week' => $monday->dayOfWeek,
        'start_time' => '09:00:00',
        'end_time' => '11:00:00',
        'is_active' => true,
    ]);

    // Partial leave 09:30 - 10:30 removes 09:30-10:00 and 10:00-10:30, leaving 09:00-09:30 and 10:30-11:00
    $partialLeave = DoctorLeave::create([
        'doctor_id' => $doctor->id,
        'start_date' => '2026-12-07',
        'end_date' => '2026-12-07',
        'start_time' => '09:30:00',
        'end_time' => '10:30:00',
        'reason' => 'Hospital Board Meeting',
    ]);

    $service = app(AvailableSlotService::class);
    $partialSlots = $service->forDate($doctor, '2026-12-07', $now);

    expect($partialSlots)->toHaveCount(2)
        ->and(array_column($partialSlots, 'start_time'))->toBe(['09:00', '10:30']);

    // Full-day leave returns []
    $partialLeave->delete();
    DoctorLeave::create([
        'doctor_id' => $doctor->id,
        'start_date' => '2026-12-07',
        'end_date' => '2026-12-07',
        'reason' => 'Annual Leave',
    ]);

    expect($service->forDate($doctor, '2026-12-07', $now))->toBe([]);
});

it('excludes past dates and past times on the current day', function () {
    $this->seed(DatabaseSeeder::class);

    $doctor = createScheduledDoctor(30);
    $today = CarbonImmutable::parse('2026-12-07 10:00:00');

    DoctorSchedule::create([
        'doctor_id' => $doctor->id,
        'day_of_week' => $today->dayOfWeek,
        'start_time' => '09:00:00',
        'end_time' => '11:30:00',
        'is_active' => true,
    ]);

    $service = app(AvailableSlotService::class);

    // Past date returns []
    expect($service->forDate($doctor, '2026-12-06', $today))->toBe([]);

    // At 10:00 on 2026-12-07, 09:00, 09:30, and 10:00 (already started) are excluded; 10:30 and 11:00 remain
    $todaySlots = $service->forDate($doctor, '2026-12-07', $today);

    expect(array_column($todaySlots, 'start_time'))->toBe(['10:30', '11:00']);
});

it('supports different slot lengths per schedule and removes already booked slots', function () {
    $this->seed(DatabaseSeeder::class);

    $doctor = createScheduledDoctor(15);
    $monday = CarbonImmutable::parse('2026-12-07');
    $now = CarbonImmutable::parse('2026-12-01 08:00:00');

    // Override shift duration to 30 minutes
    DoctorSchedule::create([
        'doctor_id' => $doctor->id,
        'day_of_week' => $monday->dayOfWeek,
        'start_time' => '09:00:00',
        'end_time' => '10:30:00',
        'slot_duration_minutes' => 30,
        'is_active' => true,
    ]);

    $service = new class extends AvailableSlotService
    {
        protected function bookedWindowsForDate(Doctor $doctor, CarbonImmutable $targetDay): array
        {
            return [
                [
                    'start' => $targetDay->setTimeFromTimeString('09:30:00'),
                    'end' => $targetDay->setTimeFromTimeString('10:00:00'),
                ],
            ];
        }
    };

    $slots = $service->forDate($doctor, '2026-12-07', $now);

    expect($slots)->toHaveCount(2)
        ->and(array_column($slots, 'start_time'))->toBe(['09:00', '10:00'])
        ->and($slots[0]['duration_minutes'])->toBe(30);
});
