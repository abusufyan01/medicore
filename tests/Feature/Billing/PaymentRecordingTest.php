<?php

declare(strict_types=1);

use App\Modules\Access\Models\Role;
use App\Modules\Auth\Models\User;
use App\Modules\Billing\Models\Service;
use App\Modules\Patients\Models\Patient;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('records partial and full payments, enforces idempotency (T-07), and blocks overpayment', function () {
    $this->seed(DatabaseSeeder::class);

    $receptionist = User::factory()->create();
    $receptionist->roles()->attach(Role::where('name', 'receptionist')->firstOrFail());

    $patient = Patient::create([
        'patient_number' => 'P-2026-000601',
        'name' => 'Nadia Kamal',
        'phone' => '03008889900',
        'date_of_birth' => '1993-11-05',
        'gender' => 'female',
        'is_active' => true,
    ]);

    $service = Service::where('code', 'CONS-SPEC')->firstOrFail(); // 2500.00

    $invoiceRes = $this->actingAs($receptionist)
        ->postJson('/api/v1/invoices', [
            'patient_id' => $patient->id,
            'issue_immediately' => true,
            'items' => [
                ['service_id' => $service->id, 'quantity' => 1],
            ],
        ])
        ->assertCreated();

    $invoiceId = (int) $invoiceRes->json('data.id');

    // 1. Missing Idempotency-Key -> 422
    $this->actingAs($receptionist)
        ->postJson("/api/v1/invoices/{$invoiceId}/payments", [
            'amount' => 1000.00,
            'method' => 'cash',
        ])
        ->assertUnprocessable();

    // 2. Partial payment (1000.00 of 2500.00) -> 201, status = partially_paid
    $firstPay = $this->actingAs($receptionist)
        ->withHeader('Idempotency-Key', 'pay-key-001')
        ->postJson("/api/v1/invoices/{$invoiceId}/payments", [
            'amount' => 1000.00,
            'method' => 'cash',
        ])
        ->assertCreated()
        ->assertJsonPath('data.invoice.status', 'partially_paid')
        ->assertJsonPath('data.invoice.paid_amount', '1000.00')
        ->assertJsonPath('data.invoice.balance_due', '1500.00');

    // 3. T-07: Replay same Idempotency-Key -> 200 OK, duplicate ignored, paid_amount stays 1000.00
    $this->actingAs($receptionist)
        ->withHeader('Idempotency-Key', 'pay-key-001')
        ->postJson("/api/v1/invoices/{$invoiceId}/payments", [
            'amount' => 1000.00,
            'method' => 'cash',
        ])
        ->assertOk()
        ->assertJsonPath('data.payment.id', $firstPay->json('data.payment.id'))
        ->assertJsonPath('data.invoice.paid_amount', '1000.00');

    // 4. Overpayment (1600.00 > 1500.00 remaining) -> 422
    $this->actingAs($receptionist)
        ->withHeader('Idempotency-Key', 'pay-key-over')
        ->postJson("/api/v1/invoices/{$invoiceId}/payments", [
            'amount' => 1600.00,
            'method' => 'card',
            'reference' => 'POS-991',
        ])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'VALIDATION_FAILED')
        ->assertJsonPath('error.fields.amount.0', 'Amount cannot exceed remaining balance of 1500.');

    // 5. Final balance payment (1500.00) -> 201, status = paid, balance_due = 0.00
    $this->actingAs($receptionist)
        ->withHeader('Idempotency-Key', 'pay-key-002')
        ->postJson("/api/v1/invoices/{$invoiceId}/payments", [
            'amount' => 1500.00,
            'method' => 'card',
            'reference' => 'POS-992',
        ])
        ->assertCreated()
        ->assertJsonPath('data.invoice.status', 'paid')
        ->assertJsonPath('data.invoice.paid_amount', '2500.00')
        ->assertJsonPath('data.invoice.balance_due', '0.00');
});
