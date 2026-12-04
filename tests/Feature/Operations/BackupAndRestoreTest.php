<?php

declare(strict_types=1);

use App\Modules\Patients\Models\Patient;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

it('creates primary and off-server backup archives, verifies checksums & row counts via timed restore, and schedules daily backups', function () {
    $this->seed(DatabaseSeeder::class);
    Storage::fake('local');
    Storage::fake('offsite');

    Patient::create([
        'patient_number' => 'P-2026-990001',
        'name' => 'Disaster Recovery Test Patient',
        'phone' => '03001234567',
        'date_of_birth' => '1988-05-20',
        'gender' => 'male',
        'is_active' => true,
    ]);

    // 1. Run automated backup -> writes to primary ('local') and replicates to off-server ('offsite')
    $this->artisan('backup:run')
        ->assertSuccessful();

    $primaryFiles = Storage::disk('local')->files('backups');
    $offsiteFiles = Storage::disk('offsite')->files('backups');

    expect($primaryFiles)->toHaveCount(1)
        ->and($offsiteFiles)->toHaveCount(1)
        ->and($offsiteFiles[0])->toBe($primaryFiles[0]);

    // 2. Run timed restore verification from off-server backup
    $this->artisan('backup:restore-verify', [
        'archive' => $offsiteFiles[0],
        '--disk' => 'offsite',
    ])->assertSuccessful();

    // 3. Confirm daily 02:00 schedule registration & runbook existence
    $events = app(Schedule::class)->events();
    $commands = collect($events)->map(fn ($e) => ($e->command ?? '').'|'.$e->expression)->all();

    expect(collect($commands)->contains(fn (string $c) => str_contains($c, 'backup:run') && str_contains($c, '0 2 * * *')))
        ->toBeTrue()
        ->and(file_exists(base_path('docs/OPERATIONS_RUNBOOK.md')))
        ->toBeTrue();
});
