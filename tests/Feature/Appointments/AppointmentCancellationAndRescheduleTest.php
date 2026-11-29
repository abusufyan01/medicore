<?php

declare(strict_types=1);

use App\Modules\Access\Models\Role;
use App\Modules\Appointments\Models\Appointment;
use App\Modules\Auth\Models\User;
use App\Modules\Doctors\Models\Department;
use App\Modules\Doctors\Models\Doctor;
use App\Modules\Doctors\Models\DoctorSchedule;
use App\Modules\Patients\Models\Patient;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

function makeTestActor(string $role): User
{
    $user = User::factory()->create();
    $user->roles()->attach(Role::where('name', $role)->firstOrFail());

    return $user;
}

it('cancels paid appointments with tiered billing refund, frees slot, and reschedules with payment transfer (BR-APT-10)', function () {
    $this->seed(DatabaseSeeder::class);

    $receptionist = makeTestActor('receptionist');
    $patientUser = makeTestActor('patient');
    $otherPatientUser = makeTestActor('patient');

    $patient = Patient::create([
        'patient_number' => 'P-2026-003001',
        'user_id' => $patientUser->id,
        'name' => 'Farhan Ali',
        'phone' => '03007771122',
        'date_of_birth' => '1989-04-12',
        'gender' => 'male',
        'is_active' => true,
    ]);

    Patient::create([
        'patient_number' => 'P-2026-003002',
        'user_id' => $otherPatientUser->id,
        'name' => 'Sara Khan',
        'phone' => '03007773344',
        'date_of_birth' => '1992-09-01',
        'gender' => 'female',
        'is_active' => true,
    ]);

    $doctor = Doctor::create([
        'doctor_number' => 'D-2026-000201',
        'department_id' => Department::firstOrFail()->id,
        'name' => 'Dr. Tariq Mahmood',
        'license_number' => 'PMC-88201',
        'consultation_fee' => 2000.00,
        'is_active' => true,
    ]);

    $doctorUser = makeTestActor('doctor');

    $doctor = Doctor::create([
        'doctor_number' => 'D-2026-000201',
        'user_id' => $doctorUser->id,
        'department_id' => Department::firstOrFail()->id,
        'name' => 'Dr. Tariq Mahmood',
        'license_number' => 'PMC-88201',
        'consultation_fee' => 2000.00,
        'is_active' => true,
    ]);

    $targetDate = Carbon::now()->addDays(3);
    DoctorSchedule::create([
        'doctor_id' => $doctor->id,
        'day_of_week' => $targetDate->dayOfWeek,
        'start_time' => '09:00:00',
        'end_time' => '13:00:00',
        'slot_duration_minutes' => 30,
        'is_active' => true,
    ]);

    $dateStr = $targetDate->format('Y-m-d');

    // 1. Book 09:00 and pay in full (2000.00)
    $book1 = $this->actingAs($patientUser)
        ->postJson('/api/v1/appointments', [
            'doctor_id' => $doctor->id,
            'appointment_date' => $dateStr,
            'start_time' => '09:00',
        ])
        ->assertCreated();

    $apt1Id = (int) $book1->json('data.id');
    $inv1Id = (int) $book1->json('data.invoice_id');

    $this->actingAs($receptionist)
        ->withHeader('Idempotency-Key', 'apt-pay-full-1')
        ->postJson("/api/v1/invoices/{$inv1Id}/payments", [
            'amount' => 2000.00,
            'method' => 'cash',
        ])
        ->assertCreated();

    // 2. BR-APT-10: Patient reschedules 09:00 -> 10:00; payment moves to new appointment's invoice & 09:00 frees up
    $rescheduled = $this->actingAs($patientUser)
        ->postJson("/api/v1/appointments/{$apt1Id}/reschedule", [
            'appointment_date' => $dateStr,
            'start_time' => '10:00',
            'reason' => 'Morning transport delay',
        ])
        ->assertCreated()
        ->assertJsonPath('data.rescheduled_from_id', $apt1Id)
        ->assertJsonPath('data.start_time', '10:00')
        ->assertJsonPath('data.status', 'confirmed')
        ->assertJsonPath('data.invoice.status', 'paid')
        ->assertJsonPath('data.invoice.paid_amount', '2000.00');

    expect(Appointment::findOrFail($apt1Id)->status)->toBe('cancelled')
        ->and(Appointment::findOrFail($apt1Id)->is_active)->toBeNull();

    // Another patient can now book the freed 09:00 slot
    $this->actingAs($otherPatientUser)
        ->postJson('/api/v1/appointments', [
            'doctor_id' => $doctor->id,
            'appointment_date' => $dateStr,
            'start_time' => '09:00',
        ])
        ->assertCreated();

    // 3. Cancel the rescheduled 10:00 appointment (>24h away -> 100% refund = 2000.00)
    $apt2Id = (int) $rescheduled->json('data.id');
    $this->actingAs($patientUser)
        ->postJson("/api/v1/appointments/{$apt2Id}/cancel", [
            'reason' => 'Travel plans changed',
        ])
        ->assertOk()
        ->assertJsonPath('data.status', 'cancelled')
        ->assertJsonPath('data.refund_amount', '2000.00')
        ->assertJsonPath('data.invoice.paid_amount', '0.00');
});
