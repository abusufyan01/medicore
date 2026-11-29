<?php

declare(strict_types=1);

namespace App\Modules\Billing\Services;

use App\Modules\Billing\Models\Expense;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;

class BillingDashboardService
{
    /**
     * Compute reconciled financial metrics across invoices, payments, refunds, and expenses.
     *
     * @return array{
     *   period: array{from: string|null, to: string|null},
     *   invoices: array{
     *     total_count: int,
     *     draft_count: int,
     *     issued_count: int,
     *     partially_paid_count: int,
     *     paid_count: int,
     *     cancelled_count: int,
     *     gross_subtotal: string,
     *     total_discounts: string,
     *     total_tax: string,
     *     net_billed: string,
     *     recorded_paid_amount: string,
     *     outstanding_receivables: string
     *   },
     *   ledger: array{
     *     gross_payments_collected: string,
     *     completed_refunds: string,
     *     pending_refunds: string,
     *     net_collections: string,
     *     recorded_expenses: string,
     *     voided_expenses: string,
     *     net_cash_position: string
     *   },
     *   reconciliation: array{
     *     invoice_vs_ledger_variance: string,
     *     is_balanced: bool
     *   }
     * }
     */
    public function summary(?string $from = null, ?string $to = null): array
    {
        $invoiceQuery = Invoice::query()
            ->when($from !== null && $from !== '', fn ($q) => $q->whereDate('created_at', '>=', $from))
            ->when($to !== null && $to !== '', fn ($q) => $q->whereDate('created_at', '<=', $to));

        $activeInvoices = (clone $invoiceQuery)->where('status', '!=', Invoice::STATUS_CANCELLED);

        $grossSubtotal = round((float) (clone $activeInvoices)->sum('subtotal'), 2);
        $totalDiscounts = round((float) (clone $activeInvoices)->sum('discount_amount'), 2);
        $totalTax = round((float) (clone $activeInvoices)->sum('tax_amount'), 2);
        $netBilled = round((float) (clone $activeInvoices)->sum('total'), 2);
        $recordedPaidOnInvoices = round((float) (clone $activeInvoices)->sum('paid_amount'), 2);
        $outstanding = max(0.0, round($netBilled - $recordedPaidOnInvoices, 2));

        $paymentQuery = Payment::query()
            ->when($from !== null && $from !== '', fn ($q) => $q->whereDate('paid_at', '>=', $from))
            ->when($to !== null && $to !== '', fn ($q) => $q->whereDate('paid_at', '<=', $to));

        $grossPayments = round((float) (clone $paymentQuery)
            ->where('type', Payment::TYPE_PAYMENT)
            ->where('status', Payment::STATUS_COMPLETED)
            ->sum('amount'), 2);

        $completedRefunds = round((float) (clone $paymentQuery)
            ->where('type', Payment::TYPE_REFUND)
            ->where('status', Payment::STATUS_COMPLETED)
            ->sum('amount'), 2);

        $pendingRefunds = round((float) (clone $paymentQuery)
            ->where('type', Payment::TYPE_REFUND)
            ->where('status', Payment::STATUS_PENDING_APPROVAL)
            ->sum('amount'), 2);

        $netCollections = round($grossPayments - $completedRefunds, 2);

        $expenseQuery = Expense::query()
            ->when($from !== null && $from !== '', fn ($q) => $q->whereDate('expense_date', '>=', $from))
            ->when($to !== null && $to !== '', fn ($q) => $q->whereDate('expense_date', '<=', $to));

        $recordedExpenses = round((float) (clone $expenseQuery)
            ->where('status', Expense::STATUS_RECORDED)
            ->sum('amount'), 2);

        $voidedExpenses = round((float) (clone $expenseQuery)
            ->where('status', Expense::STATUS_VOIDED)
            ->sum('amount'), 2);

        $netCashPosition = round($netCollections - $recordedExpenses, 2);

        // Variance between invoice.paid_amount sum and (completed payments - completed refunds)
        $variance = round($recordedPaidOnInvoices - $netCollections, 2);

        return [
            'period' => [
                'from' => $from !== '' ? $from : null,
                'to' => $to !== '' ? $to : null,
            ],
            'invoices' => [
                'total_count' => (clone $invoiceQuery)->count(),
                'draft_count' => (clone $invoiceQuery)->where('status', Invoice::STATUS_DRAFT)->count(),
                'issued_count' => (clone $invoiceQuery)->where('status', Invoice::STATUS_ISSUED)->count(),
                'partially_paid_count' => (clone $invoiceQuery)->where('status', Invoice::STATUS_PARTIALLY_PAID)->count(),
                'paid_count' => (clone $invoiceQuery)->where('status', Invoice::STATUS_PAID)->count(),
                'cancelled_count' => (clone $invoiceQuery)->where('status', Invoice::STATUS_CANCELLED)->count(),
                'gross_subtotal' => number_format($grossSubtotal, 2, '.', ''),
                'total_discounts' => number_format($totalDiscounts, 2, '.', ''),
                'total_tax' => number_format($totalTax, 2, '.', ''),
                'net_billed' => number_format($netBilled, 2, '.', ''),
                'recorded_paid_amount' => number_format($recordedPaidOnInvoices, 2, '.', ''),
                'outstanding_receivables' => number_format($outstanding, 2, '.', ''),
            ],
            'ledger' => [
                'gross_payments_collected' => number_format($grossPayments, 2, '.', ''),
                'completed_refunds' => number_format($completedRefunds, 2, '.', ''),
                'pending_refunds' => number_format($pendingRefunds, 2, '.', ''),
                'net_collections' => number_format($netCollections, 2, '.', ''),
                'recorded_expenses' => number_format($recordedExpenses, 2, '.', ''),
                'voided_expenses' => number_format($voidedExpenses, 2, '.', ''),
                'net_cash_position' => number_format($netCashPosition, 2, '.', ''),
            ],
            'reconciliation' => [
                'invoice_vs_ledger_variance' => number_format($variance, 2, '.', ''),
                'is_balanced' => abs($variance) < 0.005,
            ],
        ];
    }
}
