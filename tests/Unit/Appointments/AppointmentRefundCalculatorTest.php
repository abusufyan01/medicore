<?php

declare(strict_types=1);

use App\Modules\Appointments\Services\AppointmentRefundCalculator;
use Database\Seeders\SystemDefaultsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

it('calculates T-03 refund tiers accurately at 30h (100%), 10h (50%), 1h (0%), and hospital cancellation (100%)', function () {
    $this->seed(SystemDefaultsSeeder::class);

    $calculator = app(AppointmentRefundCalculator::class);
    $slotStart = Carbon::parse('2026-12-10 10:00:00');
    $paid = 3000.00;

    // 30 hours before -> 100% (3000.00)
    $at30h = $calculator->calculate($paid, $slotStart, $slotStart->copy()->subHours(30), 'patient');
    expect($at30h['percentage'])->toBe(100)
        ->and($at30h['refund_amount'])->toBe('3000.00');

    // 10 hours before -> 50% (1500.00)
    $at10h = $calculator->calculate($paid, $slotStart, $slotStart->copy()->subHours(10), 'patient');
    expect($at10h['percentage'])->toBe(50)
        ->and($at10h['refund_amount'])->toBe('1500.00');

    // 1 hour before -> 0% (0.00)
    $at1h = $calculator->calculate($paid, $slotStart, $slotStart->copy()->subHour(), 'patient');
    expect($at1h['percentage'])->toBe(0)
        ->and($at1h['refund_amount'])->toBe('0.00');

    // Hospital cancellation at 1 hour before -> 100% (3000.00)
    $hospitalAt1h = $calculator->calculate($paid, $slotStart, $slotStart->copy()->subHour(), 'hospital');
    expect($hospitalAt1h['percentage'])->toBe(100)
        ->and($hospitalAt1h['refund_amount'])->toBe('3000.00');
});
