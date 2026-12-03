<?php

declare(strict_types=1);

use App\Modules\Access\Models\Role;
use App\Modules\Appointments\Models\Appointment;
use App\Modules\Auth\Models\User;
use App\Modules\Billing\Models\Expense;
use App\Modules\Billing\Models\ExpenseCategory;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Consultations\Models\Consultation;
use App\Modules\Consultations\Models\ConsultationDiagnosis;
use App\Modules\Consultations\Models\Diagnosis;
use App\Modules\Doctors\Models\Department;
use App\Modules\Doctors\Models\Doctor;
use App\Modules\Doctors\Models\Specialization;
use App\Modules\Patients\Models\Patient;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function makeReportActor(string $role): User
{
    $user = User::factory()->create();
    $user->roles()->attach(Role::where('name', $role)->firstOrFail());

    return $user;
}

it('reconciles operational, clinical, and financial report totals while excluding void invoices and voided expenses', function () {
    $this->seed(DatabaseSeeder::class);

    $admin = User::where('email', config('hms.admin_email'))->firstOrFail();
    $accountant = makeReportActor('accountant');
    $doctorUser = makeReportActor('doctor');
    $receptionist = makeReportActor('receptionist');

    $department = Department::firstOrFail();
    $specialization = Specialization::firstOrFail();

    $doctor = Doctor::create([
        'doctor_number' => 'D-2026-009801',
        'user_id' => $doctorUser->id,
        'department_id' => $department->id,
        'specialization_id' => $specialization->id,
        'name' => 'Dr.Kamran Iqbal',
        'license_number' => 'PMC-98001',
        'consultation_fee' => 3000.00,
        'is_active' => true,
    ]);

    $patient = Patient::create([
        'patient_number' => 'P-2026-098001',
        'name' => 'Zafar Abbas',
        'phone' => '03003334455',
        'date_of_birth' => '1986-02-11',
        'gender' => 'male',
        'is_active' => true,
    ]);

    $today = now()->format('Y-m-d');

    $apt1 = Appointment::create([
        'appointment_number' => 'APT-2026-098001',
        'patient_id' => $patient->id,
        'doctor_id' => $doctor->id,
        'department_id' => $department->id,
        'booked_by' => $admin->id,
        'appointment_date' => $today,
        'start_time' => '10:00:00',
        'end_time' => '10:30:00',
        'status' => Appointment::STATUS_COMPLETED,
        'is_active' => true,
        'consultation_fee_snapshot' => '3000.00',
    ]);

    $consultation = Consultation::create([
        'consultation_number' => 'CON-2026-098001',
        'appointment_id' => $apt1->id,
        'patient_id' => $patient->id,
        'doctor_id' => $doctor->id,
        'department_id' => $department->id,
        'status' => Consultation::STATUS_COMPLETED,
        'started_at' => now()->subHour(),
        'completed_at' => now(),
    ]);

    $diag = Diagnosis::where('code', 'I10')->firstOrFail();
    ConsultationDiagnosis::create([
        'consultation_id' => $consultation->id,
        'diagnosis_id' => $diag->id,
        'type' => 'primary',
    ]);

    // Active Invoice (3000.00) with 2500.00 payment and 500.00 refund -> net collected = 2000.00
    $activeInv = Invoice::create([
        'invoice_number' => 'INV-2026-098001',
        'patient_id' => $patient->id,
        'appointment_id' => $apt1->id,
        'created_by' => $admin->id,
        'status' => Invoice::STATUS_PARTIALLY_PAID,
        'subtotal' => '3000.00',
        'discount_amount' => '0.00',
        'tax_amount' => '0.00',
        'total_amount' => '3000.00',
        'amount_paid' => '2000.00',
        'balance_due' => '1000.00',
        'issued_at' => now(),
    ]);

    $pay = Payment::create([
        'payment_number' => 'PAY-2026-098001',
        'invoice_id' => $activeInv->id,
        'recorded_by' => $admin->id,
        'idempotency_key' => 'idem-report-pay-001',
        'type' => 'payment',
        'status' => 'completed',
        'amount' => '2500.00',
        'method' => 'card',
        'paid_at' => now(),
    ]);

    Payment::create([
        'payment_number' => 'REF-2026-098001',
        'invoice_id' => $activeInv->id,
        'original_payment_id' => $pay->id,
        'recorded_by' => $admin->id,
        'approved_by' => $admin->id,
        'idempotency_key' => 'idem-report-ref-001',
        'type' => 'refund',
        'status' => 'completed',
        'amount' => '500.00',
        'method' => 'card',
        'notes' => 'Partial discount refund',
        'paid_at' => now(),
        'approved_at' => now(),
    ]);

    // Void/Cancelled Invoice (9999.00) -> MUST be excluded from financial totals
    Invoice::create([
        'invoice_number' => 'INV-2026-098002',
        'patient_id' => $patient->id,
        'created_by' => $admin->id,
        'status' => Invoice::STATUS_CANCELLED,
        'subtotal' => '9999.00',
        'discount_amount' => '0.00',
        'tax_amount' => '0.00',
        'total_amount' => '9999.00',
        'amount_paid' => '0.00',
        'balance_due' => '0.00',
        'issued_at' => now(),
    ]);

    $activeInv->forceFill([
        'total' => '3000.00',
        'paid_amount' => '2000.00',
    ])->save();

    $expenseCategory = ExpenseCategory::firstOrCreate(
        ['code' => 'EXP-SUP'],
        ['name' => 'Medical Supplies', 'is_active' => true]
    );

    // Active Expense (800.00) + Voided Expense (5000.00) -> only 800.00 counted
    Expense::create([
        'expense_number' => 'EXP-2026-098001',
        'category_id' => $expenseCategory->id,
        'recorded_by' => $admin->id,
        'title' => 'Surgical gloves',
        'amount' => '800.00',
        'expense_date' => $today,
        'payment_method' => 'cash',
        'status' => Expense::STATUS_RECORDED,
    ]);

    Expense::create([
        'expense_number' => 'EXP-2026-098002',
        'category_id' => $expenseCategory->id,
        'recorded_by' => $admin->id,
        'voided_by' => $admin->id,
        'title' => 'Voided duplicate entry',
        'amount' => '5000.00',
        'expense_date' => $today,
        'payment_method' => 'cash',
        'status' => Expense::STATUS_VOIDED,
        'voided_at' => now(),
        'void_reason' => 'Duplicate entry',
    ]);

    // 1. Financial Report reconciliation (Accountant allowed; Doctor blocked -> 403)
    $this->actingAs($doctorUser)
        ->getJson("/api/v1/reports/financial?date_from={$today}&date_to={$today}")
        ->assertForbidden();

    $this->actingAs($accountant)
        ->getJson("/api/v1/reports/financial?date_from={$today}&date_to={$today}")
        ->assertOk()
        ->assertJsonPath('data.totals.active_invoices_count', 1)
        ->assertJsonPath('data.totals.invoiced_total', '3000.00')
        ->assertJsonPath('data.totals.gross_collected', '2500.00')
        ->assertJsonPath('data.totals.refunds_total', '500.00')
        ->assertJsonPath('data.totals.net_collected', '2000.00')
        ->assertJsonPath('data.totals.expenses_total', '800.00')
        ->assertJsonPath('data.totals.net_operating_surplus', '1200.00');

    // 2. Clinical Report (Doctor allowed; Accountant blocked -> 403)
    $this->actingAs($accountant)
        ->getJson("/api/v1/reports/clinical?date_from={$today}&date_to={$today}")
        ->assertForbidden();

    $this->actingAs($doctorUser)
        ->getJson("/api/v1/reports/clinical?date_from={$today}&date_to={$today}")
        ->assertOk()
        ->assertJsonPath('data.totals.consultations_completed', 1)
        ->assertJsonPath('data.rows.0.code', 'I10');

    // 3. Operational Report (Receptionist & Admin allowed)
    $this->actingAs($receptionist)
        ->getJson("/api/v1/reports/operational?date_from={$today}&date_to={$today}")
        ->assertOk()
        ->assertJsonPath('data.totals.appointments_total', 1)
        ->assertJsonPath('data.totals.appointments_completed', 1);
});
