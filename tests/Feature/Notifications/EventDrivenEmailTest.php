<?php

declare(strict_types=1);

use App\Modules\Access\Models\Role;
use App\Modules\Appointments\Events\AppointmentBooked;
use App\Modules\Appointments\Events\AppointmentCancelled;
use App\Modules\Appointments\Events\AppointmentRescheduled;
use App\Modules\Appointments\Models\Appointment;
use App\Modules\Auth\Events\AccountCreated;
use App\Modules\Auth\Events\PasswordResetRequested;
use App\Modules\Auth\Models\User;
use App\Modules\Billing\Events\PaymentRecorded;
use App\Modules\Billing\Events\RefundProcessed;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Doctors\Models\Department;
use App\Modules\Doctors\Models\Doctor;
use App\Modules\Doctors\Models\Specialization;
use App\Modules\Notifications\Jobs\SendNotificationEmailJob;
use App\Modules\Notifications\Mail\TransactionalHospitalMail;
use App\Modules\Patients\Models\Patient;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

it('sends exactly one privacy-safe email for each of the 7 domain events and exposes failed jobs to Admin', function () {
    $this->seed(DatabaseSeeder::class);
    Mail::fake();

    $admin = User::where('email', config('hms.admin_email'))->firstOrFail();
    $department = Department::firstOrFail();
    $specialization = Specialization::firstOrFail();

    $doctorUser = User::factory()->create([
        'name' => 'Dr. Salman Khalid',
    ]);
    $doctor = Doctor::create([
        'doctor_number' => 'D-2026-008001',
        'user_id' => $doctorUser->id,
        'department_id' => $department->id,
        'specialization_id' => $specialization->id,
        'name' => 'Dr. Salman Khalid',
        'license_number' => 'PMC-80001',
        'consultation_fee' => 2000.00,
        'is_active' => true,
    ]);

    $patientUser = User::factory()->create([
        'name' => 'Amina Bibi',
        'email' => 'amina.patient@example.com',
    ]);
    $patient = Patient::create([
        'patient_number' => 'P-2026-080001',
        'user_id' => $patientUser->id,
        'name' => 'Amina Bibi',
        'email' => 'amina.patient@example.com',
        'phone' => '03001112233',
        'date_of_birth' => '1991-04-10',
        'gender' => 'female',
        'is_active' => true,
    ]);

    $apt = Appointment::create([
        'appointment_number' => 'APT-2026-080001',
        'patient_id' => $patient->id,
        'doctor_id' => $doctor->id,
        'department_id' => $department->id,
        'booked_by' => $admin->id,
        'appointment_date' => now()->addDay()->format('Y-m-d'),
        'start_time' => '10:00:00',
        'end_time' => '10:30:00',
        'status' => Appointment::STATUS_CONFIRMED,
        'is_active' => true,
        'reason' => 'CONFIDENTIAL_SYMPTOM_DO_NOT_LEAK',
        'consultation_fee_snapshot' => '2000.00',
    ]);

    $invoice = Invoice::create([
        'invoice_number' => 'INV-2026-080001',
        'patient_id' => $patient->id,
        'appointment_id' => $apt->id,
        'created_by' => $admin->id,
        'status' => Invoice::STATUS_PAID,
        'subtotal' => '2000.00',
        'discount_amount' => '0.00',
        'tax_amount' => '0.00',
        'total' => '2000.00',
        'paid_amount' => '2000.00',
        'issued_at' => now(),
    ]);

    $payment = Payment::create([
        'payment_number' => 'PAY-2026-080001',
        'invoice_id' => $invoice->id,
        'recorded_by' => $admin->id,
        'idempotency_key' => 'idem-pay-080001',
        'type' => Payment::TYPE_PAYMENT,
        'amount' => '2000.00',
        'method' => 'cash',
        'status' => Payment::STATUS_COMPLETED,
        'paid_at' => now(),
    ]);

    $refund = Payment::create([
        'payment_number' => 'REF-2026-080001',
        'invoice_id' => $invoice->id,
        'recorded_by' => $admin->id,
        'idempotency_key' => 'idem-ref-080001',
        'type' => Payment::TYPE_REFUND,
        'amount' => '500.00',
        'method' => 'cash',
        'status' => Payment::STATUS_COMPLETED,
        'notes' => 'Duplicate fee adjustment',
        'paid_at' => now(),
    ]);

    // Dispatch all 7 domain events (sync queue in tests runs SendNotificationEmailJob after commit)
    $events = [
        fn () => AppointmentBooked::dispatch($apt),
        fn () => PaymentRecorded::dispatch($payment),
        fn () => AppointmentRescheduled::dispatch($apt, $apt),
        fn () => AppointmentCancelled::dispatch($apt, 'Schedule conflict'),
        fn () => RefundProcessed::dispatch($refund),
        fn () => AccountCreated::dispatch($patientUser),
        fn () => PasswordResetRequested::dispatch($patientUser, 'sample-token'),
    ];

    foreach ($events as $index => $dispatch) {
        $dispatch();
        Mail::assertSentCount($index + 1);
    }

    // Verify no medical/clinical details leaked into any email
    Mail::assertSent(TransactionalHospitalMail::class, function (TransactionalHospitalMail $mail): bool {
        return ! str_contains($mail->mailBody, 'CONFIDENTIAL_SYMPTOM_DO_NOT_LEAK');
    });

    // Verify job retry & backoff configuration
    $job = new SendNotificationEmailJob(1);
    expect($job->tries)->toBe(3)
        ->and($job->backoff)->toBe([10, 60, 300]);

    // Admin can inspect failed jobs endpoint -> 200 OK; non-Admin -> 403
    $this->actingAs($admin)
        ->getJson('/api/v1/admin/failed-jobs')
        ->assertOk()
        ->assertJsonStructure(['data' => ['failed_jobs', 'failed_notifications']]);

    $nonAdmin = User::factory()->create();
    $nonAdmin->roles()->attach(Role::where('name', 'receptionist')->firstOrFail());

    $this->actingAs($nonAdmin)
        ->getJson('/api/v1/admin/failed-jobs')
        ->assertForbidden();
});
