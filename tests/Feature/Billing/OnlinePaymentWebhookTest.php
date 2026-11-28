<?php

declare(strict_types=1);

use App\Modules\Access\Models\Role;
use App\Modules\Auth\Models\User;
use App\Modules\Billing\Models\Payment;
use App\Modules\Patients\Models\Patient;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('initiates online checkout, rejects bad signatures, and applies valid webhooks once (T-08)', function () {
    $this->seed(DatabaseSeeder::class);

    $patientUser = User::factory()->create();
    $patientUser->roles()->attach(Role::where('name', 'patient')->firstOrFail());

    $receptionist = User::factory()->create();
    $receptionist->roles()->attach(Role::where('name', 'receptionist')->firstOrFail());

    $patient = Patient::create([
        'patient_number' => 'P-2026-000801',
        'user_id' => $patientUser->id,
        'name' => 'Zainab Riaz',
        'phone' => '03003334455',
        'date_of_birth' => '1995-08-14',
        'gender' => 'female',
        'is_active' => true,
    ]);

    $invoiceRes = $this->actingAs($receptionist)
        ->postJson('/api/v1/invoices', [
            'patient_id' => $patient->id,
            'issue_immediately' => true,
            'items' => [
                ['description' => 'Cardiology Consultation', 'quantity' => 1, 'unit_price' => 3000.00],
            ],
        ])
        ->assertCreated();

    $invoiceId = (int) $invoiceRes->json('data.id');

    // 1. Patient initiates online payment checkout -> 201
    $initRes = $this->actingAs($patientUser)
        ->postJson('/api/v1/payments/online/initiate', [
            'invoice_id' => $invoiceId,
            'gateway' => 'sandbox',
        ])
        ->assertCreated()
        ->assertJsonPath('data.gateway', 'sandbox')
        ->assertJsonPath('data.amount', '3000.00');

    $intentReference = (string) $initRes->json('data.intent_reference');
    expect($initRes->json('data.checkout.checkout_url'))->toContain($intentReference);

    $webhookBody = json_encode([
        'intent_reference' => $intentReference,
        'reference' => 'SBX-TXN-2026-9910',
        'status' => 'succeeded',
        'amount' => 3000.00,
    ], JSON_THROW_ON_ERROR);

    $secret = (string) config('hms.online_payments.sandbox_secret');
    $validSignature = hash_hmac('sha256', $webhookBody, $secret);

    // 2. T-08: Bad webhook signature rejected -> 401 UNAUTHORIZED
    $this->call(
        'POST',
        '/api/v1/webhooks/payments/sandbox',
        [],
        [],
        [],
        [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_WEBHOOK_SIGNATURE' => 'invalid-tampered-signature',
        ],
        $webhookBody
    )
        ->assertUnauthorized()
        ->assertJsonPath('error.code', 'UNAUTHENTICATED');

    expect(Payment::where('reference', 'SBX-TXN-2026-9910')->exists())->toBeFalse();

    // 3. T-08: Valid signature applied once -> 200, invoice becomes 'paid'
    $this->call(
        'POST',
        '/api/v1/webhooks/payments/sandbox',
        [],
        [],
        [],
        [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_WEBHOOK_SIGNATURE' => $validSignature,
        ],
        $webhookBody
    )
        ->assertOk()
        ->assertJsonPath('data.status', 'applied')
        ->assertJsonPath('data.already_processed', false)
        ->assertJsonPath('data.invoice_status', 'paid');

    expect(Payment::where('gateway', 'sandbox')->where('reference', 'SBX-TXN-2026-9910')->count())->toBe(1);

    // 4. T-08: Repeated webhook with same (gateway, reference) -> 200, ignored without duplicate payment
    $this->call(
        'POST',
        '/api/v1/webhooks/payments/sandbox',
        [],
        [],
        [],
        [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_WEBHOOK_SIGNATURE' => $validSignature,
        ],
        $webhookBody
    )
        ->assertOk()
        ->assertJsonPath('data.status', 'ignored_duplicate')
        ->assertJsonPath('data.already_processed', true);

    expect(Payment::where('gateway', 'sandbox')->where('reference', 'SBX-TXN-2026-9910')->count())->toBe(1);

    $this->actingAs($receptionist)
        ->getJson("/api/v1/invoices/{$invoiceId}")
        ->assertOk()
        ->assertJsonPath('data.paid_amount', '3000.00')
        ->assertJsonPath('data.status', 'paid');
});
