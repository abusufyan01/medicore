<?php

declare(strict_types=1);

use App\Modules\Access\Models\Role;
use App\Modules\Appointments\Events\AppointmentNoShow;
use App\Modules\Appointments\Jobs\ExpirePendingAppointments;
use App\Modules\Appointments\Jobs\MarkNoShows;
use App\Modules\Appointments\Models\Appointment;
use App\Modules\Auth\Models\User;
use App\Modules\Doctors\Models\Department;
use App\Modules\Doctors\Models\Specialization;
use App\Modules\Doctors\Models\Doctor;
use App\Modules\Doctors\Models\DoctorSchedule;
use App\Modules\Patients\Models\Patient;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;

uses(RefreshDatabase::class);

function makeJobActor(string $role): User
{
    $user = User::factory()->create();
    $user->roles()->attach(Role::where('name', $role)->firstOrFail());

    return $user;
}

it('expires unpaid holds past hold_expires_at and frees the slot for re-booking', function () {
    $this->seed(DatabaseSeeder::class);

    $patientUser1 = makeJobActor('patient');
    $patientUser2 = makeJobActor('patient');

    Patient::create([
        'patient_number' => 'P-2026-005001',
        'user_id' => $patientUser1->id,
        'name' => 'Raza Ali',
        'phone' => '03005551101',
        'date_of_birth' => '1992-02-10',
        'gender' => 'male',
        'is_active' => true,
    ]);

    Patient::create([
        'patient_number' => 'P-2026-005002',
        'user_id' => $patientUser2->id,
        'name' => 'Hira Tariq',
        'phone' => '03005551102',
        'date_of_birth' => '1995-07-18',
        'gender' => 'female',
        'is_active' => true,
    ]);

    $doctor = Doctor::create([
        'doctor_number' => 'D-2026-000501',
        'user_id' => makeJobActor('doctor')->id,
        'department_id' => Department::firstOrFail()->id,
        'specialization_id' => Specialization::firstOrFail()->id,
        'name' => 'Dr. Adeel Zafar',
        'license_number' => 'PMC-66501',
        'consultation_fee' => 2000.00,
        'is_active' => true,
    ]);

    $tomorrow = Carbon::tomorrow();
    DoctorSchedule::create([
        'doctor_id' => $doctor->id,
        'day_of_week' => $tomorrow->dayOfWeek,
        'start_time' => '09:00:00',
        'end_time' => '13:00:00',
        'slot_duration_minutes' => 30,
        'is_active' => true,
    ]);

    $dateStr = $tomorrow->format('Y-m-d');

    // User 1 books 09:00 -> pending_payment
    $booking1 = $this->actingAs($patientUser1)
        ->postJson('/api/v1/appointments', [
            'doctor_id' => $doctor->id,
            'appointment_date' => $dateStr,
            'start_time' => '09:00',
        ])
        ->assertCreated();

    $apt1Id = (int) $booking1->json('data.id');
    $inv1Id = (int) $booking1->json('data.invoice_id');

    // Simulate hold_expires_at passing 1 minute ago
    Appointment::whereKey($apt1Id)->update([
        'hold_expires_at' => now()->subMinute(),
    ]);

    ExpirePendingAppointments::dispatchSync();

    $expired = Appointment::with('invoice')->findOrFail($apt1Id);
    expect($expired->status)->toBe('expired')
        ->and($expired->is_active)->toBeNull()
        ->and($expired->invoice?->status)->toBe('cancelled');

    // User 2 can now book the freed 09:00 slot -> 201 Created
    $this->actingAs($patientUser2)
        ->postJson('/api/v1/appointments', [
            'doctor_id' => $doctor->id,
            'appointment_date' => $dateStr,
            'start_time' => '09:00',
        ])
        ->assertCreated();
});

it('marks confirmed appointments as no_show 30 minutes after end time and registers both jobs in scheduler', function () {
    $this->seed(DatabaseSeeder::class);
    Event::fake([AppointmentNoShow::class]);

    $receptionist = makeJobActor('receptionist');
    $department = Department::firstOrFail();

    $doctor = Doctor::create([
        'doctor_number' => 'D-2026-000502',
        'user_id' => makeJobActor('doctor')->id,
        'department_id' => $department->id,
        'specialization_id' => Specialization::firstOrFail()->id,
        'name' => 'Dr. Sadia Javed',
        'license_number' => 'PMC-66502',
        'consultation_fee' => 1800.00,
        'is_active' => true,
    ]);

    $patient1 = Patient::create([
        'patient_number' => 'P-2026-005003',
        'name' => 'Waqas Ahmed',
        'phone' => '03005551103',
        'date_of_birth' => '1988-03-14',
        'gender' => 'male',
        'is_active' => true,
    ]);

    $patient2 = Patient::create([
        'patient_number' => 'P-2026-005004',
        'name' => 'Minaal Shah',
        'phone' => '03005551104',
        'date_of_birth' => '1996-11-22',
        'gender' => 'female',
        'is_active' => true,
    ]);

    $overdueEnd = now()->subMinutes(35);
    $overdueApt = Appointment::create([
        'appointment_number' => 'APT-2026-005001',
        'patient_id' => $patient1->id,
        'doctor_id' => $doctor->id,
        'department_id' => $department->id,
        'booked_by' => $receptionist->id,
        'appointment_date' => $overdueEnd->format('Y-m-d'),
        'start_time' => $overdueEnd->copy()->subMinutes(30)->format('H:i:s'),
        'end_time' => $overdueEnd->format('H:i:s'),
        'status' => Appointment::STATUS_CONFIRMED,
        'is_active' => true,
        'consultation_fee_snapshot' => '1800.00',
    ]);

    // Ended only 10 minutes ago -> must NOT be marked no_show yet
    $recentEnd = now()->subMinutes(10);
    $recentApt = Appointment::create([
        'appointment_number' => 'APT-2026-005002',
        'patient_id' => $patient2->id,
        'doctor_id' => $doctor->id,
        'department_id' => $department->id,
        'booked_by' => $receptionist->id,
        'appointment_date' => $recentEnd->format('Y-m-d'),
        'start_time' => $recentEnd->copy()->subMinutes(30)->format('H:i:s'),
        'end_time' => $recentEnd->format('H:i:s'),
        'status' => Appointment::STATUS_CONFIRMED,
        'is_active' => true,
        'consultation_fee_snapshot' => '1800.00',
    ]);

    MarkNoShows::dispatchSync();

    expect(Appointment::findOrFail($overdueApt->id)->status)->toBe('no_show')
        ->and(Appointment::findOrFail($overdueApt->id)->is_active)->toBeNull()
        ->and(Appointment::findOrFail($recentApt->id)->status)->toBe('confirmed');

    Event::assertDispatchedTimes(AppointmentNoShow::class, 1);

    // Verify both jobs are registered in Laravel's Schedule
    $events = app(Schedule::class)->events();
    $scheduledDescriptions = collect($events)->map(fn ($e) => $e->description.'|'.$e->expression)->all();

    expect($scheduledDescriptions)
        ->toContain(ExpirePendingAppointments::class.'|* * * * *')
        ->toContain(MarkNoShows::class.'|*/15 * * * *');
});
