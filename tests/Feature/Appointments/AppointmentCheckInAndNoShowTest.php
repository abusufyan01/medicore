<?php

declare(strict_types=1);

use App\Modules\Access\Models\Role;
use App\Modules\Appointments\Events\AppointmentCheckedIn;
use App\Modules\Appointments\Events\AppointmentNoShow;
use App\Modules\Appointments\Models\Appointment;
use App\Modules\Auth\Models\User;
use App\Modules\Doctors\Models\Department;
use App\Modules\Doctors\Models\Doctor;
use App\Modules\Doctors\Models\DoctorSchedule;
use App\Modules\Doctors\Models\Specialization;
use App\Modules\Patients\Models\Patient;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;

uses(RefreshDatabase::class);

function makeCheckInActor(string $role): User
{
    $user = User::factory()->create();
    $user->roles()->attach(Role::where('name', $role)->firstOrFail());

    return $user;
}

it('assigns sequential daily tokens on same-day check-in, handles no-show, and returns 409 on invalid states', function () {
    $this->withoutMiddleware(ValidateCsrfToken::class);
    $this->seed(DatabaseSeeder::class);
    Event::fake([AppointmentCheckedIn::class, AppointmentNoShow::class]);

    $receptionist = makeCheckInActor('receptionist');
    $doctorUser = makeCheckInActor('doctor');
    $department = Department::firstOrFail();
    $specialization = Specialization::firstOrFail();

    $doctor = Doctor::create([
        'user_id' => $doctorUser->id,
        'department_id' => $department->id,
        'specialization_id' => $specialization->id,
        'license_number' => 'PMC-77301',
        'consultation_fee' => 1500.00,
        'is_active' => true,
    ]);

    $today = Carbon::today();
    $tomorrow = Carbon::tomorrow();

    DoctorSchedule::create([
        'doctor_id' => $doctor->id,
        'day_of_week' => $today->dayOfWeek,
        'start_time' => '00:00:00',
        'end_time' => '23:30:00',
        'slot_duration_minutes' => 30,
        'is_active' => true,
    ]);

    DoctorSchedule::create([
        'doctor_id' => $doctor->id,
        'day_of_week' => $tomorrow->dayOfWeek,
        'start_time' => '09:00:00',
        'end_time' => '13:00:00',
        'slot_duration_minutes' => 30,
        'is_active' => true,
    ]);

    $patients = [];
    for ($i = 1; $i <= 4; $i++) {
        $patients[$i] = Patient::create([
            'patient_number' => "P-2026-00400{$i}",
            'name' => "Patient {$i}",
            'phone' => "0300666000{$i}",
            'date_of_birth' => '1991-01-01',
            'gender' => 'male',
            'is_active' => true,
        ]);
    }

    $apt1 = Appointment::create([
        'appointment_number' => 'APT-2026-000401',
        'patient_id' => $patients[1]->id,
        'doctor_id' => $doctor->id,
        'department_id' => $department->id,
        'booked_by' => $receptionist->id,
        'appointment_date' => $today->format('Y-m-d'),
        'start_time' => '10:00:00',
        'end_time' => '10:30:00',
        'status' => Appointment::STATUS_CONFIRMED,
        'is_active' => true,
        'consultation_fee_snapshot' => '1500.00',
    ]);

    $apt2 = Appointment::create([
        'appointment_number' => 'APT-2026-000402',
        'patient_id' => $patients[2]->id,
        'doctor_id' => $doctor->id,
        'department_id' => $department->id,
        'booked_by' => $receptionist->id,
        'appointment_date' => $today->format('Y-m-d'),
        'start_time' => '10:30:00',
        'end_time' => '11:00:00',
        'status' => Appointment::STATUS_SCHEDULED,
        'is_active' => true,
        'consultation_fee_snapshot' => '1500.00',
    ]);

    $apt3 = Appointment::create([
        'appointment_number' => 'APT-2026-000403',
        'patient_id' => $patients[3]->id,
        'doctor_id' => $doctor->id,
        'department_id' => $department->id,
        'booked_by' => $receptionist->id,
        'appointment_date' => $today->format('Y-m-d'),
        'start_time' => '11:00:00',
        'end_time' => '11:30:00',
        'status' => Appointment::STATUS_CONFIRMED,
        'is_active' => true,
        'consultation_fee_snapshot' => '1500.00',
    ]);

    $futureApt = Appointment::create([
        'appointment_number' => 'APT-2026-000404',
        'patient_id' => $patients[4]->id,
        'doctor_id' => $doctor->id,
        'department_id' => $department->id,
        'booked_by' => $receptionist->id,
        'appointment_date' => $tomorrow->format('Y-m-d'),
        'start_time' => '09:00:00',
        'end_time' => '09:30:00',
        'status' => Appointment::STATUS_CONFIRMED,
        'is_active' => true,
        'consultation_fee_snapshot' => '1500.00',
    ]);

    // 1. Future appointment check-in rejected -> 409 INVALID_STATE
    $this->actingAs($receptionist)
        ->postJson("/api/v1/appointments/{$futureApt->id}/check-in")
        ->assertConflict()
        ->assertJsonPath('error.code', 'INVALID_STATE');

    // 2. First same-day check-in gets token 1 -> 200
    $this->actingAs($receptionist)
        ->postJson("/api/v1/appointments/{$apt1->id}/check-in")
        ->assertOk()
        ->assertJsonPath('data.status', 'checked_in')
        ->assertJsonPath('data.token_number', 1);

    // 3. Re-checking in an already checked-in appointment -> 409 INVALID_STATE
    $this->actingAs($receptionist)
        ->postJson("/api/v1/appointments/{$apt1->id}/check-in")
        ->assertConflict()
        ->assertJsonPath('error.code', 'INVALID_STATE');

    // 4. Second same-day check-in gets token 2 -> 200
    $this->actingAs($receptionist)
        ->postJson("/api/v1/appointments/{$apt2->id}/check-in")
        ->assertOk()
        ->assertJsonPath('data.status', 'checked_in')
        ->assertJsonPath('data.token_number', 2);

    Event::assertDispatchedTimes(AppointmentCheckedIn::class, 2);

    // 5. Third same-day appointment marked as no-show -> 200, is_active = null
    $this->actingAs($receptionist)
        ->postJson("/api/v1/appointments/{$apt3->id}/no-show", [
            'notes' => 'Patient unreachable by phone',
        ])
        ->assertOk()
        ->assertJsonPath('data.status', 'no_show');

    expect(Appointment::findOrFail($apt3->id)->is_active)->toBeNull();
    Event::assertDispatched(AppointmentNoShow::class);

    // 6. Cannot check in a no-show appointment -> 409 INVALID_STATE
    $this->actingAs($receptionist)
        ->postJson("/api/v1/appointments/{$apt3->id}/check-in")
        ->assertConflict()
        ->assertJsonPath('error.code', 'INVALID_STATE');
});
