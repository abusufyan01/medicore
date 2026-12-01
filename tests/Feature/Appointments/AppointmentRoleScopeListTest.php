<?php

declare(strict_types=1);

use App\Modules\Access\Models\Role;
use App\Modules\Appointments\Models\Appointment;
use App\Modules\Auth\Models\User;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Doctors\Models\Department;
use App\Modules\Doctors\Models\Doctor;
use App\Modules\Doctors\Models\Specialization;
use App\Modules\Patients\Models\Patient;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

function makeScopedUser(string $role): User
{
    $user = User::factory()->create();
    $user->roles()->attach(Role::where('name', $role)->firstOrFail());

    return $user;
}

it('scopes GET /appointments by role (patient own, doctor own, receptionist & admin all) with filters, sorting, and payment_status/token', function () {
    $this->seed(DatabaseSeeder::class);

    $admin = User::where('email', config('hms.admin_email'))->firstOrFail();
    $receptionist = makeScopedUser('receptionist');
    $doctorUserA = makeScopedUser('doctor');
    $doctorUserB = makeScopedUser('doctor');
    $patientUser1 = makeScopedUser('patient');
    $patientUser2 = makeScopedUser('patient');

    $department = Department::firstOrFail();
    $specialization = Specialization::firstOrFail();

    $doctorA = Doctor::create([
        'user_id' => $doctorUserA->id,
        'department_id' => $department->id,
        'specialization_id' => $specialization->id,
        'license_number' => 'PMC-55601',
        'consultation_fee' => 2000.00,
        'is_active' => true,
    ]);

    $doctorB = Doctor::create([
        'user_id' => $doctorUserB->id,
        'department_id' => $department->id,
        'specialization_id' => $specialization->id,
        'license_number' => 'PMC-55602',
        'consultation_fee' => 2500.00,
        'is_active' => true,
    ]);

    $patient1 = Patient::create([
        'patient_number' => 'P-2026-006001',
        'user_id' => $patientUser1->id,
        'name' => 'Kamran Siddiqui',
        'phone' => '03004441101',
        'date_of_birth' => '1987-06-15',
        'gender' => 'male',
        'is_active' => true,
    ]);

    $patient2 = Patient::create([
        'patient_number' => 'P-2026-006002',
        'user_id' => $patientUser2->id,
        'name' => 'Zoya Hassan',
        'phone' => '03004441102',
        'date_of_birth' => '1993-09-21',
        'gender' => 'female',
        'is_active' => true,
    ]);

    $today = Carbon::today()->format('Y-m-d');
    $tomorrow = Carbon::tomorrow()->format('Y-m-d');

    $inv1 = Invoice::create([
        'invoice_number' => 'INV-2026-006001',
        'patient_id' => $patient1->id,
        'created_by' => $receptionist->id,
        'status' => Invoice::STATUS_PAID,
        'subtotal' => '2000.00',
        'discount_amount' => '0.00',
        'tax_amount' => '0.00',
        'total' => '2000.00',
        'paid_amount' => '2000.00',
    ]);

    $inv2 = Invoice::create([
        'invoice_number' => 'INV-2026-006002',
        'patient_id' => $patient2->id,
        'created_by' => $receptionist->id,
        'status' => Invoice::STATUS_ISSUED,
        'subtotal' => '2500.00',
        'discount_amount' => '0.00',
        'tax_amount' => '0.00',
        'total' => '2500.00',
        'paid_amount' => '0.00',
    ]);

    // Apt 1: Patient 1 with Doctor A (today, checked_in, token 1, paid)
    $apt1 = Appointment::create([
        'appointment_number' => 'APT-2026-006001',
        'patient_id' => $patient1->id,
        'doctor_id' => $doctorA->id,
        'department_id' => $department->id,
        'invoice_id' => $inv1->id,
        'booked_by' => $receptionist->id,
        'appointment_date' => $today,
        'start_time' => '09:00:00',
        'end_time' => '09:30:00',
        'status' => Appointment::STATUS_CHECKED_IN,
        'token_number' => 1,
        'is_active' => true,
        'consultation_fee_snapshot' => '2000.00',
    ]);

    // Apt 2: Patient 2 with Doctor B (tomorrow, pending_payment, issued)
    $apt2 = Appointment::create([
        'appointment_number' => 'APT-2026-006002',
        'patient_id' => $patient2->id,
        'doctor_id' => $doctorB->id,
        'department_id' => $department->id,
        'invoice_id' => $inv2->id,
        'booked_by' => $receptionist->id,
        'appointment_date' => $tomorrow,
        'start_time' => '11:00:00',
        'end_time' => '11:30:00',
        'status' => Appointment::STATUS_PENDING_PAYMENT,
        'is_active' => true,
        'consultation_fee_snapshot' => '2500.00',
    ]);

    // Apt 3: Patient 1 with Doctor B (tomorrow, confirmed)
    $apt3 = Appointment::create([
        'appointment_number' => 'APT-2026-006003',
        'patient_id' => $patient1->id,
        'doctor_id' => $doctorB->id,
        'department_id' => $department->id,
        'booked_by' => $receptionist->id,
        'appointment_date' => $tomorrow,
        'start_time' => '12:00:00',
        'end_time' => '12:30:00',
        'status' => Appointment::STATUS_CONFIRMED,
        'is_active' => true,
        'consultation_fee_snapshot' => '2500.00',
    ]);

    // 1. Patient 1 sees only own 2 appointments (even if passing doctor=doctorB or patient=patient2)
    $p1Res = $this->actingAs($patientUser1)
        ->getJson('/api/v1/appointments?sort_by=appointment_date&sort_dir=asc')
        ->assertOk();

    expect($p1Res->json('meta.total'))->toBe(2)
        ->and(collect($p1Res->json('data'))->pluck('id')->all())->toBe([$apt1->id, $apt3->id])
        ->and($p1Res->json('data.0.payment_status'))->toBe('paid')
        ->and($p1Res->json('data.0.token'))->toBe(1);

    $this->actingAs($patientUser1)
        ->getJson("/api/v1/appointments?patient={$patient2->id}")
        ->assertOk()
        ->assertJsonPath('meta.total', 0);

    // 2. Doctor A sees only own 1 appointment
    $dARes = $this->actingAs($doctorUserA)
        ->getJson('/api/v1/appointments')
        ->assertOk();

    expect($dARes->json('meta.total'))->toBe(1)
        ->and($dARes->json('data.0.id'))->toBe($apt1->id);

    // 3. Doctor B sees only own 2 appointments
    $dBRes = $this->actingAs($doctorUserB)
        ->getJson('/api/v1/appointments')
        ->assertOk();

    expect($dBRes->json('meta.total'))->toBe(2)
        ->and(collect($dBRes->json('data'))->pluck('id')->all())->toEqualCanonicalizing([$apt2->id, $apt3->id]);

    // 4. Receptionist sees all 3 and can filter by date, doctor, patient, status + paginate
    $recAll = $this->actingAs($receptionist)
        ->getJson('/api/v1/appointments?per_page=2')
        ->assertOk();

    expect($recAll->json('meta.total'))->toBe(3)
        ->and(count($recAll->json('data')))->toBe(2);

    $recFiltered = $this->actingAs($receptionist)
        ->getJson("/api/v1/appointments?date={$tomorrow}&doctor={$doctorB->id}&patient={$patient2->id}&status=pending_payment")
        ->assertOk();

    expect($recFiltered->json('meta.total'))->toBe(1)
        ->and($recFiltered->json('data.0.id'))->toBe($apt2->id)
        ->and($recFiltered->json('data.0.payment_status'))->toBe('issued')
        ->and($recFiltered->json('data.0.token'))->toBeNull();

    // 5. Admin sees all 3 appointments
    $adminRes = $this->actingAs($admin)
        ->getJson('/api/v1/appointments')
        ->assertOk();

    expect($adminRes->json('meta.total'))->toBe(3);
});
