<?php

declare(strict_types=1);

use App\Modules\Access\Models\Role;
use App\Modules\Auth\Models\User;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Patients\Models\Patient;
use App\Modules\Reports\Models\ReportExport;
use App\Shared\Audit\AuditLog;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

it('queues format=csv report export, generates private CSV, notifies user, enforces owner download policy, and audits every step', function () {
    $this->seed(DatabaseSeeder::class);
    Storage::fake('local');
    Mail::fake();

    $admin = User::where('email', config('hms.admin_email'))->firstOrFail();

    $accountant = User::factory()->create(['email' => 'acc.export@example.com']);
    $accountant->roles()->attach(Role::where('name', 'accountant')->firstOrFail());

    $otherAccountant = User::factory()->create(['email' => 'other.acc@example.com']);
    $otherAccountant->roles()->attach(Role::where('name', 'accountant')->firstOrFail());

    $patient = Patient::create([
        'patient_number' => 'P-2026-099001',
        'name' => 'Nadia Pervez',
        'phone' => '03002223344',
        'date_of_birth' => '1989-12-01',
        'gender' => 'female',
        'is_active' => true,
    ]);

    $invoice = Invoice::create([
        'invoice_number' => 'INV-2026-099001',
        'patient_id' => $patient->id,
        'created_by' => $admin->id,
        'status' => Invoice::STATUS_PAID,
        'subtotal' => '4500.00',
        'discount_amount' => '0.00',
        'tax_amount' => '0.00',
        'total_amount' => '4500.00',
        'amount_paid' => '4500.00',
        'balance_due' => '0.00',
        'issued_at' => now(),
    ]);

    Payment::create([
        'payment_number' => 'PAY-2026-099001',
        'invoice_id' => $invoice->id,
        'recorded_by' => $admin->id,
        'idempotency_key' => 'idem-csv-export-test-001',
        'amount' => '4500.00',
        'method' => 'bank_transfer',
        'paid_at' => now(),
    ]);

    $today = now()->format('Y-m-d');

    // 1. Request format=csv -> 202 Accepted (sync queue runs GenerateReportCsvExportJob in test)
    $exportRes = $this->actingAs($accountant)
        ->getJson("/api/v1/reports/financial?format=csv&date_from={$today}&date_to={$today}")
        ->assertStatus(202)
        ->assertJsonPath('data.report_type', 'financial');

    $exportId = (int) $exportRes->json('data.id');
    $export = ReportExport::findOrFail($exportId);

    expect($export->status)->toBe(ReportExport::STATUS_READY)
        ->and($export->row_count)->toBe(1)
        ->and($export->file_path)->not->toBeNull();

    Storage::disk('local')->assertExists((string) $export->file_path);

    // 2. Notification created with private download link
    $notification = Notification::where('user_id', $accountant->id)
        ->where('event_key', 'report.export_ready')
        ->first();

    expect($notification)->not->toBeNull()
        ->and($notification?->body)->toContain("/api/v1/reports/exports/{$exportId}/download");

    // 3. Another accountant cannot download someone else's private export -> 403 FORBIDDEN
    $this->actingAs($otherAccountant)
        ->get("/api/v1/reports/exports/{$exportId}/download")
        ->assertForbidden();

    // 4. Requesting accountant downloads CSV -> 200 OK with CSV content
    $downloadRes = $this->actingAs($accountant)
        ->get("/api/v1/reports/exports/{$exportId}/download")
        ->assertOk();

    $csvContent = $downloadRes->streamedContent();
    expect($csvContent)->toContain('PAY-2026-099001')
        ->and($csvContent)->toContain('Nadia Pervez');

    // 5. Audit log recorded requested, completed, and downloaded events
    $events = AuditLog::where('auditable_type', ReportExport::class)
        ->where('auditable_id', $exportId)
        ->pluck('event')
        ->all();

    expect($events)->toContain('report_export.requested')
        ->toContain('report_export.completed')
        ->toContain('report_export.downloaded');
});
