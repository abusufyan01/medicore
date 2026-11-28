<?php

declare(strict_types=1);

use App\Modules\Access\Models\Role;
use App\Modules\Auth\Models\User;
use App\Modules\Billing\Events\RefundApprovalRequested;
use App\Modules\Patients\Models\Patient;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;

uses(RefreshDatabase::class);

function createUserForRole(string $roleName): User
{
    $user = User::factory()->create();
    $user->roles()->attach(Role::where('name', $roleName)->firstOrFail());

    return $user;
}

it('enforces refund limits, Admin approval, and prevents requester self-approval (T-13)', function () {
    $this->seed(DatabaseSeeder::class);
    Event::fake([RefundApprovalRequested::class]);

    $adminA = User::where('email', config('hms.admin_email'))->firstOrFail();
    $adminB = createUserForRole('admin');
    $accountant = createUserForRole('accountant');

    $patient = Patient::create([
        'patient_number' => 'P-2026-000701',
        'name' => 'Kamran Akmal',
        'phone' => '03001119988',
        'date_of_birth' => '1985-03-22',
        'gender' => 'male',
        'is_active' => true,
    ]);

    // 1. Discount over limit (1000) blocked for non-Admin -> 403
    $this->actingAs($accountant)
        ->postJson('/api/v1/invoices', [
            'patient_id' => $patient->id,
            'discount_amount' => 1500.00,
            'items' => [
                ['description' => 'Surgical Package', 'quantity' => 1, 'unit_price' => 12000.00],
            ],
        ])
        ->assertForbidden();

    // 2. Create and pay a 12,000.00 invoice in full
    $invoiceRes = $this->actingAs($accountant)
        ->postJson('/api/v1/invoices', [
            'patient_id' => $patient->id,
            'issue_immediately' => true,
            'items' => [
                ['description' => 'Surgical Package', 'quantity' => 1, 'unit_price' => 12000.00],
            ],
        ])
        ->assertCreated();

    $invoiceId = (int) $invoiceRes->json('data.id');

    $paymentRes = $this->actingAs($accountant)
        ->withHeader('Idempotency-Key', 'pay-surg-01')
        ->postJson("/api/v1/invoices/{$invoiceId}/payments", [
            'amount' => 12000.00,
            'method' => 'bank',
            'reference' => 'IBFT-9901',
        ])
        ->assertCreated();

    $paymentId = (int) $paymentRes->json('data.payment.id');

    // 3. Refund above paid amount (13,000 > 12,000) -> 422
    $this->actingAs($accountant)
        ->withHeader('Idempotency-Key', 'ref-over-01')
        ->postJson("/api/v1/payments/{$paymentId}/refund", [
            'amount' => 13000.00,
            'notes' => 'Over refund attempt',
        ])
        ->assertUnprocessable();

    // 4. Small refund within limit (2000 <= 5000) -> auto-completes immediately
    $this->actingAs($accountant)
        ->withHeader('Idempotency-Key', 'ref-small-01')
        ->postJson("/api/v1/payments/{$paymentId}/refund", [
            'amount' => 2000.00,
            'notes' => 'Partial diagnostic waiver',
        ])
        ->assertCreated()
        ->assertJsonPath('data.refund.type', 'refund')
        ->assertJsonPath('data.refund.original_payment_id', $paymentId)
        ->assertJsonPath('data.refund.status', 'completed')
        ->assertJsonPath('data.invoice.paid_amount', '10000.00')
        ->assertJsonPath('data.invoice.status', 'partially_paid');

    // 5. T-13: Large refund over limit (7000 > 5000) requested by Admin A -> pending_approval + dispatches event
    $largeRefundRes = $this->actingAs($adminA)
        ->withHeader('Idempotency-Key', 'ref-large-01')
        ->postJson("/api/v1/payments/{$paymentId}/refund", [
            'amount' => 7000.00,
            'notes' => 'Procedure cancelled by patient',
        ])
        ->assertCreated()
        ->assertJsonPath('data.refund.status', 'pending_approval')
        ->assertJsonPath('data.invoice.paid_amount', '10000.00');

    Event::assertDispatched(RefundApprovalRequested::class);

    $largeRefundId = (int) $largeRefundRes->json('data.refund.id');

    // Accountant cannot approve -> 403
    $this->actingAs($accountant)
        ->postJson("/api/v1/payments/{$largeRefundId}/approve-refund")
        ->assertForbidden();

    // T-13: Requester (Admin A) cannot approve own refund -> 403
    $this->actingAs($adminA)
        ->postJson("/api/v1/payments/{$largeRefundId}/approve-refund")
        ->assertForbidden();

    // Second Admin (Admin B) approves -> 200, paid_amount drops to 3000.00
    $this->actingAs($adminB)
        ->postJson("/api/v1/payments/{$largeRefundId}/approve-refund")
        ->assertOk()
        ->assertJsonPath('data.refund.status', 'completed')
        ->assertJsonPath('data.refund.approved_by', $adminB->id)
        ->assertJsonPath('data.invoice.paid_amount', '3000.00')
        ->assertJsonPath('data.invoice.status', 'partially_paid');
});
