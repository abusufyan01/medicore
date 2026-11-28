<?php

declare(strict_types=1);

use App\Modules\Access\Models\Role;
use App\Modules\Auth\Models\User;
use App\Modules\Billing\Models\Service;
use App\Modules\Patients\Models\Patient;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function makeRoleUser(string $roleName): User
{
    $user = User::factory()->create();
    $user->roles()->attach(Role::where('name', $roleName)->firstOrFail());

    return $user;
}

it('creates INV-YYYY-NNNNNN drafts, locks issued invoices (BR-BIL-03), and enforces role policies', function () {
    $this->seed(DatabaseSeeder::class);

    $receptionist = makeRoleUser('receptionist');
    $accountant = makeRoleUser('accountant');
    $patientUserA = makeRoleUser('patient');
    $patientUserB = makeRoleUser('patient');

    $patientA = Patient::create([
        'patient_number' => 'P-2026-000501',
        'user_id' => $patientUserA->id,
        'name' => 'Tariq Jamil',
        'phone' => '03005551111',
        'date_of_birth' => '1988-02-10',
        'gender' => 'male',
        'is_active' => true,
    ]);

    $patientB = Patient::create([
        'patient_number' => 'P-2026-000502',
        'user_id' => $patientUserB->id,
        'name' => 'Sana Tariq',
        'phone' => '03005552222',
        'date_of_birth' => '1991-07-19',
        'gender' => 'female',
        'is_active' => true,
    ]);

    $service = Service::where('code', 'CONS-SPEC')->firstOrFail();

    // Receptionist creates a draft invoice
    $created = $this->actingAs($receptionist)
        ->postJson('/api/v1/invoices', [
            'patient_id' => $patientA->id,
            'items' => [
                ['service_id' => $service->id, 'quantity' => 1],
            ],
        ])
        ->assertCreated()
        ->assertJsonPath('data.status', 'draft')
        ->assertJsonPath('data.total', '2500.00');

    $invoiceId = (int) $created->json('data.id');
    expect($created->json('data.invoice_number'))->toStartWith('INV-');

    // Draft can be updated
    $this->actingAs($receptionist)
        ->patchJson("/api/v1/invoices/{$invoiceId}", [
            'discount_amount' => 500.00,
            'notes' => 'Senior citizen discount',
        ])
        ->assertOk()
        ->assertJsonPath('data.total', '2000.00');

    // Issue the invoice -> status becomes 'issued'
    $this->actingAs($receptionist)
        ->postJson("/api/v1/invoices/{$invoiceId}/issue")
        ->assertOk()
        ->assertJsonPath('data.status', 'issued');

    // BR-BIL-03: Issued invoice is locked against edits -> 409 INVALID_STATE
    $this->actingAs($accountant)
        ->patchJson("/api/v1/invoices/{$invoiceId}", ['notes' => 'Tamper attempt'])
        ->assertConflict()
        ->assertJsonPath('error.code', 'INVALID_STATE');

    // Patient A can view own invoice -> 200; Patient B gets 403
    $this->actingAs($patientUserA)
        ->getJson("/api/v1/invoices/{$invoiceId}")
        ->assertOk();

    $this->actingAs($patientUserB)
        ->getJson("/api/v1/invoices/{$invoiceId}")
        ->assertForbidden();

    // Accountant can cancel unpaid issued invoice -> 200
    $this->actingAs($accountant)
        ->postJson("/api/v1/invoices/{$invoiceId}/cancel", ['reason' => 'Entered in error'])
        ->assertOk()
        ->assertJsonPath('data.status', 'cancelled');
});
