<?php

declare(strict_types=1);

use App\Modules\Access\Models\Role;
use App\Modules\Auth\Models\User;
use App\Modules\Patients\Models\Patient;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('downloads valid invoice and receipt PDFs and enforces ownership and permission checks', function () {
    $this->seed(DatabaseSeeder::class);

    $receptionist = User::factory()->create();
    $receptionist->roles()->attach(Role::where('name', 'receptionist')->firstOrFail());

    $patientUserA = User::factory()->create();
    $patientUserA->roles()->attach(Role::where('name', 'patient')->firstOrFail());

    $patientUserB = User::factory()->create();
    $patientUserB->roles()->attach(Role::where('name', 'patient')->firstOrFail());

    $patientA = Patient::create([
        'patient_number' => 'P-2026-000901',
        'user_id' => $patientUserA->id,
        'name' => 'Bilal Saeed',
        'phone' => '03004445566',
        'date_of_birth' => '1990-06-12',
        'gender' => 'male',
        'is_active' => true,
    ]);

    $invoiceRes = $this->actingAs($receptionist)
        ->postJson('/api/v1/invoices', [
            'patient_id' => $patientA->id,
            'issue_immediately' => true,
            'items' => [
                ['description' => 'General Consultation', 'quantity' => 1, 'unit_price' => 1500.00],
            ],
        ])
        ->assertCreated();

    $invoiceId = (int) $invoiceRes->json('data.id');
    $invoiceNumber = (string) $invoiceRes->json('data.invoice_number');

    $payRes = $this->actingAs($receptionist)
        ->withHeader('Idempotency-Key', 'pdf-pay-01')
        ->postJson("/api/v1/invoices/{$invoiceId}/payments", [
            'amount' => 1500.00,
            'method' => 'cash',
        ])
        ->assertCreated();

    $paymentId = (int) $payRes->json('data.payment.id');
    $paymentNumber = (string) $payRes->json('data.payment.payment_number');

    // Patient A downloads own invoice PDF -> 200 application/pdf (%PDF-)
    $invPdf = $this->actingAs($patientUserA)
        ->get("/api/v1/invoices/{$invoiceId}/pdf")
        ->assertOk();

    expect($invPdf->headers->get('content-type'))->toContain('application/pdf')
        ->and($invPdf->headers->get('content-disposition'))->toContain("{$invoiceNumber}.pdf")
        ->and((string) $invPdf->getContent())->toStartWith('%PDF-');

    // Patient A downloads own payment receipt PDF -> 200 application/pdf (%PDF-)
    $recPdf = $this->actingAs($patientUserA)
        ->get("/api/v1/payments/{$paymentId}/pdf")
        ->assertOk();

    expect($recPdf->headers->get('content-type'))->toContain('application/pdf')
        ->and($recPdf->headers->get('content-disposition'))->toContain("{$paymentNumber}.pdf")
        ->and((string) $recPdf->getContent())->toStartWith('%PDF-');

    // Patient B cannot download Patient A's invoice or receipt -> 403
    $this->actingAs($patientUserB)
        ->getJson("/api/v1/invoices/{$invoiceId}/pdf")
        ->assertForbidden();

    $this->actingAs($patientUserB)
        ->getJson("/api/v1/payments/{$paymentId}/pdf")
        ->assertForbidden();
});
