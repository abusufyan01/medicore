<?php

declare(strict_types=1);

namespace App\Modules\Billing\Services;

use App\Shared\Exceptions\DomainException;
use App\Shared\Exceptions\ErrorCode;

class InvoiceCalculator
{
    /**
     * Calculate line-by-line and aggregate invoice totals rounded to 2 decimal places.
     *
     * @param  list<array{service_id?: int|null, description: string, quantity: int, unit_price: float|int|string, discount_amount?: float|int|string, tax_rate?: float|int|string}>  $rawItems
     * @return array{
     *   items: list<array{service_id: int|null, description: string, quantity: int, unit_price: string, discount_amount: string, tax_rate: string, tax_amount: string, line_total: string}>,
     *   subtotal: string,
     *   discount_amount: string,
     *   tax_amount: string,
     *   total: string
     * }
     */
    public function calculate(array $rawItems, float $invoiceDiscount = 0.0): array
    {
        $calculatedItems = [];
        $grossSubtotal = 0.0;
        $totalLineDiscounts = 0.0;
        $totalTax = 0.0;

        foreach ($rawItems as $index => $item) {
            $quantity = (int) $item['quantity'];
            $unitPrice = round((float) $item['unit_price'], 2);
            $lineGross = round($quantity * $unitPrice, 2);
            $lineDiscount = round((float) ($item['discount_amount'] ?? 0.0), 2);

            if ($lineDiscount < 0.0 || $lineDiscount > $lineGross) {
                throw new DomainException(
                    ErrorCode::ValidationFailed,
                    'Line item discount cannot exceed the line subtotal.',
                    ["items.{$index}.discount_amount" => ['Discount must be between 0 and the line subtotal.']]
                );
            }

            $taxableAmount = round($lineGross - $lineDiscount, 2);
            $taxRate = round((float) ($item['tax_rate'] ?? 0.0), 2);
            $taxAmount = round($taxableAmount * ($taxRate / 100.0), 2);
            $lineTotal = round($taxableAmount + $taxAmount, 2);

            $grossSubtotal = round($grossSubtotal + $lineGross, 2);
            $totalLineDiscounts = round($totalLineDiscounts + $lineDiscount, 2);
            $totalTax = round($totalTax + $taxAmount, 2);

            $calculatedItems[] = [
                'service_id' => isset($item['service_id']) ? (int) $item['service_id'] : null,
                'description' => trim($item['description']),
                'quantity' => $quantity,
                'unit_price' => number_format($unitPrice, 2, '.', ''),
                'discount_amount' => number_format($lineDiscount, 2, '.', ''),
                'tax_rate' => number_format($taxRate, 2, '.', ''),
                'tax_amount' => number_format($taxAmount, 2, '.', ''),
                'line_total' => number_format($lineTotal, 2, '.', ''),
            ];
        }

        $extraDiscount = round($invoiceDiscount, 2);
        $combinedDiscount = round($totalLineDiscounts + $extraDiscount, 2);

        if ($combinedDiscount < 0.0 || $combinedDiscount > $grossSubtotal) {
            throw new DomainException(
                ErrorCode::ValidationFailed,
                'Total discount cannot exceed invoice subtotal.',
                ['discount_amount' => ['Discount cannot exceed the invoice subtotal.']]
            );
        }

        // If an invoice-level discount is applied on top of line items, adjust tax proportionally
        if ($extraDiscount > 0.0 && ($grossSubtotal - $totalLineDiscounts) > 0.0) {
            $netBeforeExtra = round($grossSubtotal - $totalLineDiscounts, 2);
            $ratio = max(0.0, ($netBeforeExtra - $extraDiscount) / $netBeforeExtra);
            $totalTax = round($totalTax * $ratio, 2);
        }

        $total = round(($grossSubtotal - $combinedDiscount) + $totalTax, 2);

        return [
            'items' => $calculatedItems,
            'subtotal' => number_format($grossSubtotal, 2, '.', ''),
            'discount_amount' => number_format($combinedDiscount, 2, '.', ''),
            'tax_amount' => number_format($totalTax, 2, '.', ''),
            'total' => number_format($total, 2, '.', ''),
        ];
    }
}
