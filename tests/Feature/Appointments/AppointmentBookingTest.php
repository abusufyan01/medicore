<?php

declare(strict_types=1);

use App\Modules\Access\Models\Role;
use App\Modules\Appointments\Events\AppointmentBooked;
use App\Modules\Appointments\Models\Appointment;
use App\Modules\Auth\Models\User;
use App\Modules\Doctors\Models\Department;
use App\Modules\Doctors\Models\Doctor;
use App\Modules\Doctors\Models\DoctorSchedule;
use App\Modules\Doctors\Models\Specialization;
use App\Modules\Patients\Models\Patient;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;

uses(RefreshDatabase::class);

function makeRoleAccount(string $roleName): User
{
    $user = User::factory()->create();
    $user->roles()->attach(Role::where('name', $roleName)->firstOrFail());

    return $user;
}

it('books slot atomically with fee snapshot invoice, enforces BR-APT-04, and returns 409 SLOT_TAKEN on double booking (T-01)', function () {
    $this->seed(DatabaseSeeder::class);
    Event::fake([AppointmentBooked::class]);

    $patientUser1 = makeRoleAccount('patient');
    $patientUser2 = makeRoleAccount('patient');
    $doctorUser1 = makeRoleAccount('doctor');
    $doctorUser2 = makeRoleAccount('doctor');

    $patient1 = Patient::create([
        'patient_number' => 'P-2026-002001',
        'user_id' => $patientUser1->id,
        'name' => 'Usman Ghani',
        'phone' => '03001112233',
        'date_of_birth' => '1990-01-15',
        'gender' => 'male',
        'is_active' => true,
    ]);

    $patient2 = Patient::create([
        'patient_number' => 'P-2026-002002',
        'user_id' => $patientUser2->id,
        'name' => 'Ayesha Noor',
        'phone' => '03004445566',
        'date_of_birth' => '1994-05-20',
        'gender' => 'female',
        'is_active' => true,
    ]);

    $department = Department::firstOrFail();
    $specialization = Specialization::firstOrFail();

    $doctor = Doctor::create([
        'user_id' => $doctorUser1->id,
        'department_id' => $department->id,
        'specialization_id' => $specialization->id,
        'license_number' => 'PMC-99101',
        'consultation_fee' => 3000.00,
        'is_active' => true,
    ]);

    $nextMonday = Carbon::now()->next(Carbon::MONDAY);

    DoctorSchedule::create([
        'doctor_id' => $doctor->id,
        'day_of_week' => $nextMonday->dayOfWeek,
        'start_time' => '09:00:00',
        'end_time' => '13:00:00',
        'slot_duration_minutes' => 30,
        'is_active' => true,
    ]);

    $dateStr = $nextMonday->format('Y-m-d');

    // 1. User 1 books 09:00 slot -> 201 Created, pending_payment, fee snapshot 3000.00 + issued invoice
    $firstBooking = $this->actingAs($patientUser1)
        ->postJson('/api/v1/appointments', [
            'doctor_id' => $doctor->id,
            'appointment_date' => $dateStr,
            'start_time' => '09:00',
            'reason' => 'Routine cardiac checkup',
        ])
        ->assertCreated()
        ->assertJsonPath('data.status', 'pending_payment')
        ->assertJsonPath('data.consultation_fee_snapshot', '3000.00')
        ->assertJsonPath('data.invoice.status', 'issued')
        ->assertJsonPath('data.invoice.total', '3000.00');

    expect($firstBooking->json('data.appointment_number'))->toStartWith('APT-')
        ->and($firstBooking->json('data.hold_expires_at'))->not->toBeNull();

    Event::assertDispatched(AppointmentBooked::class);

    // Doctor updates consultation fee later — existing appointment & invoice snapshot must stay 3000.00
    $doctor->update(['consultation_fee' => 4500.00]);
    expect(Appointment::findOrFail($firstBooking->json('data.id'))->consultation_fee_snapshot)->toBe('3000.00');

    // 2. T-01: User 2 attempts to book the exact same 09:00 slot -> 409 SLOT_TAKEN
    $this->actingAs($patientUser2)
        ->postJson('/api/v1/appointments', [
            'doctor_id' => $doctor->id,
            'appointment_date' => $dateStr,
            'start_time' => '09:00',
        ])
        ->assertConflict()
        ->assertJsonPath('error.code', 'SLOT_TAKEN');

    // 3. BR-APT-04: Patient 1 cannot double-book another doctor at the same 09:00 slot -> 409 CONFLICT
    $doctor2 = Doctor::create([
        'user_id' => $doctorUser2->id,
        'department_id' => $department->id,
        'specialization_id' => $specialization->id,
        'license_number' => 'PMC-99102',
        'consultation_fee' => 2000.00,
        'is_active' => true,
    ]);

    DoctorSchedule::create([
        'doctor_id' => $doctor2->id,
        'day_of_week' => $nextMonday->dayOfWeek,
        'start_time' => '09:00:00',
        'end_time' => '12:00:00',
        'slot_duration_minutes' => 30,
        'is_active' => true,
    ]);

    $this->actingAs($patientUser1)
        ->postJson('/api/v1/appointments', [
            'doctor_id' => $doctor2->id,
            'appointment_date' => $dateStr,
            'start_time' => '09:00',
        ])
        ->assertConflict()
        ->assertJsonPath('error.code', 'INVALID_STATE');
});
