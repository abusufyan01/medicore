<?php

declare(strict_types=1);

use App\Modules\Access\Models\Role;
use App\Modules\Auth\Models\User;
use App\Modules\Billing\Events\RefundApprovalRequested;
use App\Modules\Billing\Models\ExpenseCategory;
use App\Modules\Billing\Models\Service;
use App\Modules\Patients\Models\Patient;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;

uses(RefreshDatabase::class);

function qaUserWithRole(string $roleName): User
{
    $user = User::factory()->create();
    $user->roles()->attach(Role::where('name', $roleName)->firstOrFail());

    return $user;
}

it('reconciles a complete hospital sample across T-06, T-07, T-08, T-13, expenses, and dashboard', function () {
    $this->seed(DatabaseSeeder::class);
    Event::fake([RefundApprovalRequested::class]);

    $adminA = User::where('email', config('hms.admin_email'))->firstOrFail();
    $adminB = qaUserWithRole('admin');
    $accountant = qaUserWithRole('accountant');
    $receptionist = qaUserWithRole('receptionist');

    $patient = Patient::create([
        'patient_number' => 'P-2026-001001',
        'name' => 'Haris Mehmood',
        'phone' => '03009998877',
        'date_of_birth' => '1984-09-15',
        'gender' => 'male',
        'is_active' => true,
    ]);

    $specService = Service::where('code', 'CONS-SPEC')->firstOrFail(); // 2500.00
    $icuService = Service::where('code', 'BED-ICU')->firstOrFail();    // 18000.00

    // --- T-06: Invoice #1 with discount & tax calculation + draft lock ---
    // Item 1: 1 x 2500.00 = 2500.00, discount 200.00, tax 0% -> 2300.00
    // Item 2: 2 x 1000.00 = 2000.00, discount 0.00, tax 10% (200.00) -> 2200.00
    // Gross = 4500.00, Discount = 200.00, Tax = 200.00, Total = 4500.00
    $inv1Res = $this->actingAs($receptionist)
        ->postJson('/api/v1/invoices', [
            'patient_id' => $patient->id,
            'items' => [
                ['service_id' => $specService->id, 'quantity' => 1, 'discount_amount' => 200.00],
                ['description' => 'Lab Panel', 'quantity' => 2, 'unit_price' => 1000.00, 'tax_rate' => 10.00],
            ],
        ])
        ->assertCreated()
        ->assertJsonPath('data.subtotal', '4500.00')
        ->assertJsonPath('data.discount_amount', '200.00')
        ->assertJsonPath('data.tax_amount', '200.00')
        ->assertJsonPath('data.total', '4500.00');

    $inv1Id = (int) $inv1Res->json('data.id');

    $this->actingAs($receptionist)
        ->postJson("/api/v1/invoices/{$inv1Id}/issue")
        ->assertOk();

    // Locked after issue
    $this->actingAs($receptionist)
        ->patchJson("/api/v1/invoices/{$inv1Id}", ['notes' => 'Should fail'])
        ->assertConflict();

    // --- T-07: Partial + full idempotent payments on Invoice #1 ---
    $pay1Res = $this->actingAs($receptionist)
        ->withHeader('Idempotency-Key', 'qa-inv1-p1')
        ->postJson("/api/v1/invoices/{$inv1Id}/payments", [
            'amount' => 2000.00,
            'method' => 'cash',
        ])
        ->assertCreated()
        ->assertJsonPath('data.invoice.status', 'partially_paid');

    // Replay duplicate -> ignored
    $this->actingAs($receptionist)
        ->withHeader('Idempotency-Key', 'qa-inv1-p1')
        ->postJson("/api/v1/invoices/{$inv1Id}/payments", [
            'amount' => 2000.00,
            'method' => 'cash',
        ])
        ->assertOk()
        ->assertJsonPath('data.invoice.paid_amount', '2000.00');

    // Final payment -> paid
    $this->actingAs($receptionist)
        ->withHeader('Idempotency-Key', 'qa-inv1-p2')
        ->postJson("/api/v1/invoices/{$inv1Id}/payments", [
            'amount' => 2500.00,
            'method' => 'card',
            'reference' => 'CARD-QA-1',
        ])
        ->assertCreated()
        ->assertJsonPath('data.invoice.status', 'paid');

    // --- T-08: Online payment checkout & webhook on Invoice #2 (18,000.00) ---
    $inv2Res = $this->actingAs($accountant)
        ->postJson('/api/v1/invoices', [
            'patient_id' => $patient->id,
            'issue_immediately' => true,
            'items' => [
                ['service_id' => $icuService->id, 'quantity' => 1],
            ],
        ])
        ->assertCreated();

    $inv2Id = (int) $inv2Res->json('data.id');

    $initRes = $this->actingAs($accountant)
        ->postJson('/api/v1/payments/online/initiate', [
            'invoice_id' => $inv2Id,
            'gateway' => 'sandbox',
        ])
        ->assertCreated();

    $intentRef = (string) $initRes->json('data.intent_reference');
    $webhookJson = json_encode([
        'intent_reference' => $intentRef,
        'reference' => 'SBX-QA-7700',
        'status' => 'succeeded',
        'amount' => 18000.00,
    ], JSON_THROW_ON_ERROR);

    $sig = hash_hmac('sha256', $webhookJson, (string) config('hms.online_payments.sandbox_secret'));

    // Invalid sig rejected
    $this->call('POST', '/api/v1/webhooks/payments/sandbox', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_ACCEPT' => 'application/json',
        'HTTP_X_WEBHOOK_SIGNATURE' => 'bad-sig',
    ], $webhookJson)->assertUnauthorized();

    // Valid sig applied once
    $this->call('POST', '/api/v1/webhooks/payments/sandbox', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_ACCEPT' => 'application/json',
        'HTTP_X_WEBHOOK_SIGNATURE' => $sig,
    ], $webhookJson)->assertOk()->assertJsonPath('data.status', 'applied');

    // Repeated sig ignored
    $this->call('POST', '/api/v1/webhooks/payments/sandbox', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_ACCEPT' => 'application/json',
        'HTTP_X_WEBHOOK_SIGNATURE' => $sig,
    ], $webhookJson)->assertOk()->assertJsonPath('data.status', 'ignored_duplicate');

    // --- T-13: Large refund (6,000.00 > 5,000.00) on Invoice #2's payment ---
    $inv2Detail = $this->actingAs($accountant)->getJson("/api/v1/invoices/{$inv2Id}")->assertOk();
    $onlinePaymentId = (int) $inv2Detail->json('data.payments.0.id');

    $refRes = $this->actingAs($adminA)
        ->withHeader('Idempotency-Key', 'qa-ref-6000')
        ->postJson("/api/v1/payments/{$onlinePaymentId}/refund", [
            'amount' => 6000.00,
            'notes' => 'Early ICU discharge adjustment',
        ])
        ->assertCreated()
        ->assertJsonPath('data.refund.status', 'pending_approval');

    $refundId = (int) $refRes->json('data.refund.id');

    // Requester cannot self-approve -> 403
    $this->actingAs($adminA)
        ->postJson("/api/v1/payments/{$refundId}/approve-refund")
        ->assertForbidden();

    // Second Admin approves -> 200
    $this->actingAs($adminB)
        ->postJson("/api/v1/payments/{$refundId}/approve-refund")
        ->assertOk()
        ->assertJsonPath('data.refund.status', 'completed');

    // --- Expenses: 1 recorded (3,500.00) and 1 voided (1,200.00) ---
    $cat = ExpenseCategory::where('code', 'UTIL')->firstOrFail();

    $this->actingAs($accountant)
        ->postJson('/api/v1/expenses', [
            'category_id' => $cat->id,
            'title' => 'Electricity Bill',
            'amount' => 3500.00,
            'expense_date' => now()->format('Y-m-d'),
            'payment_method' => 'bank',
        ])
        ->assertCreated();

    $voidExp = $this->actingAs($accountant)
        ->postJson('/api/v1/expenses', [
            'category_id' => $cat->id,
            'title' => 'Wrong Entry',
            'amount' => 1200.00,
            'expense_date' => now()->format('Y-m-d'),
            'payment_method' => 'cash',
        ])
        ->assertCreated();

    $this->actingAs($accountant)
        ->postJson('/api/v1/expenses/'.$voidExp->json('data.id').'/void', [
            'reason' => 'Duplicate entry',
        ])
        ->assertOk();

    // --- Reconcile Dashboard ---
    // Invoices: Inv1 (4500.00) + Inv2 (18000.00) = 22500.00 net_billed
    // Gross Payments: 2000 + 2500 + 18000 = 22500.00
    // Completed Refunds: 6000.00 -> Net Collections = 16500.00
    // Outstanding Receivables: 22500.00 - 16500.00 = 6000.00
    // Recorded Expenses: 3500.00 -> Net Cash Position = 16500.00 - 3500.00 = 13000.00
    // Variance: 0.00 (is_balanced = true)
    $this->actingAs($accountant)
        ->getJson('/api/v1/billing/dashboard')
        ->assertOk()
        ->assertJsonPath('data.invoices.total_count', 2)
        ->assertJsonPath('data.invoices.paid_count', 1)
        ->assertJsonPath('data.invoices.partially_paid_count', 1)
        ->assertJsonPath('data.invoices.gross_subtotal', '22500.00')
        ->assertJsonPath('data.invoices.total_discounts', '200.00')
        ->assertJsonPath('data.invoices.total_tax', '200.00')
        ->assertJsonPath('data.invoices.net_billed', '22500.00')
        ->assertJsonPath('data.invoices.recorded_paid_amount', '16500.00')
        ->assertJsonPath('data.invoices.outstanding_receivables', '6000.00')
        ->assertJsonPath('data.ledger.gross_payments_collected', '22500.00')
        ->assertJsonPath('data.ledger.completed_refunds', '6000.00')
        ->assertJsonPath('data.ledger.net_collections', '16500.00')
        ->assertJsonPath('data.ledger.recorded_expenses', '3500.00')
        ->assertJsonPath('data.ledger.voided_expenses', '1200.00')
        ->assertJsonPath('data.ledger.net_cash_position', '13000.00')
        ->assertJsonPath('data.reconciliation.invoice_vs_ledger_variance', '0.00')
        ->assertJsonPath('data.reconciliation.is_balanced', true);
});
