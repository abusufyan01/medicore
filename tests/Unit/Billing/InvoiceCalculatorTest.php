<?php

declare(strict_types=1);

use App\Modules\Billing\Services\InvoiceCalculator;

it('matches worked T-06 totals with line discounts, tax rates, and 2-decimal rounding', function () {
    $calculator = new InvoiceCalculator;

    // Item 1: 2 x 1500.00 = 3000.00, discount 200.00 -> taxable 2800.00, tax 5% = 140.00 -> line_total 2940.00
    // Item 2: 1 x 333.33 = 333.33, discount 0.00 -> taxable 333.33, tax 10% = 33.33 -> line_total 366.66
    // Gross subtotal = 3333.33, discount = 200.00, tax = 173.33, total = 3306.66
    $result = $calculator->calculate([
        [
            'description' => 'Specialist Consultation',
            'quantity' => 2,
            'unit_price' => 1500.00,
            'discount_amount' => 200.00,
            'tax_rate' => 5.00,
        ],
        [
            'description' => 'Diagnostic Panel',
            'quantity' => 1,
            'unit_price' => 333.33,
            'discount_amount' => 0.00,
            'tax_rate' => 10.00,
        ],
    ]);

    expect($result['subtotal'])->toBe('3333.33')
        ->and($result['discount_amount'])->toBe('200.00')
        ->and($result['tax_amount'])->toBe('173.33')
        ->and($result['total'])->toBe('3306.66');
});
