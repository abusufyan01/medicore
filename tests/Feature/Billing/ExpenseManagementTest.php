<?php

declare(strict_types=1);

use App\Modules\Access\Models\Role;
use App\Modules\Auth\Models\User;
use App\Modules\Billing\Models\Expense;
use App\Modules\Billing\Models\ExpenseCategory;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

it('allows Accountant and Admin to record, update, attach private files, and void expenses with audit trail', function () {
    $this->seed(DatabaseSeeder::class);
    Storage::fake('local');

    $accountant = User::factory()->create();
    $accountant->roles()->attach(Role::where('name', 'accountant')->firstOrFail());

    $receptionist = User::factory()->create();
    $receptionist->roles()->attach(Role::where('name', 'receptionist')->firstOrFail());

    $category = ExpenseCategory::where('code', 'MED-SUP')->firstOrFail();

    // Receptionist is denied -> 403
    $this->actingAs($receptionist)
        ->getJson('/api/v1/expenses')
        ->assertForbidden();

    // Accountant creates expense with private attachment -> 201
    $receipt = UploadedFile::fake()->create('supplier-bill.pdf', 120, 'application/pdf');

    $created = $this->actingAs($accountant)
        ->post('/api/v1/expenses', [
            'category_id' => $category->id,
            'title' => 'Sterile Gloves & Syringes Batch',
            'vendor_name' => 'MedLine Distributors',
            'amount' => 14500.00,
            'expense_date' => '2026-11-29',
            'payment_method' => 'bank',
            'reference' => 'CHQ-4412',
            'attachment' => $receipt,
        ], ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('data.status', 'recorded')
        ->assertJsonPath('data.has_attachment', true);

    $expenseId = (int) $created->json('data.id');
    $expense = Expense::findOrFail($expenseId);

    expect($expense->expense_number)->toStartWith('EXP-')
        ->and($expense->attachment_path)->not->toBeNull();
    Storage::disk('local')->assertExists((string) $expense->attachment_path);

    // Download private attachment -> 200
    $this->actingAs($accountant)
        ->get("/api/v1/expenses/{$expenseId}/attachment")
        ->assertOk();

    // Update expense while recorded -> 200
    $this->actingAs($accountant)
        ->patchJson("/api/v1/expenses/{$expenseId}", [
            'amount' => 15000.00,
            'notes' => 'Adjusted for delivery surcharge',
        ])
        ->assertOk()
        ->assertJsonPath('data.amount', '15000.00');

    // Void with reason (never deleted) -> 200
    $this->actingAs($accountant)
        ->postJson("/api/v1/expenses/{$expenseId}/void", [
            'reason' => 'Duplicate vendor invoice entry',
        ])
        ->assertOk()
        ->assertJsonPath('data.status', 'voided')
        ->assertJsonPath('data.void_reason', 'Duplicate vendor invoice entry');

    // Voided expense cannot be edited -> 409 INVALID_STATE
    $this->actingAs($accountant)
        ->patchJson("/api/v1/expenses/{$expenseId}", ['amount' => 1000.00])
        ->assertConflict()
        ->assertJsonPath('error.code', 'INVALID_STATE');

    // Audit trail recorded
    expect(
        DB::table('audit_logs')
            ->whereIn('auditable_type', ['Expense', Expense::class])
            ->where('auditable_id', (string) $expenseId)
            ->count()
    )->toBeGreaterThanOrEqual(3);
});
