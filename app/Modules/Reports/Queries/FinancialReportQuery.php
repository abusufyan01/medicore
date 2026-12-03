<?php

declare(strict_types=1);

namespace App\Modules\Reports\Queries;

use App\Modules\Billing\Models\Expense;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class FinancialReportQuery
{
    /**
     * Financial reconciliation report:
     * - Excludes cancelled/void invoices
     * - Counts only succeeded payments (excluding failed/pending/refunded payments)
     * - Excludes voided expenses
     *
     * @param  array{date_from?: string|null, date_to?: string|null, method?: string|null, page?: int, per_page?: int}  $filters
     * @return array{
     *   filters: array<string, mixed>,
     *   totals: array<string, string|int>,
     *   rows: list<array<string, mixed>>,
     *   meta: array{current_page: int, per_page: int, total: int, last_page: int}
     * }
     */
    public function execute(array $filters): array
    {
        $dateFrom = $filters['date_from'] ?? now()->startOfMonth()->format('Y-m-d');
        $dateTo = $filters['date_to'] ?? now()->format('Y-m-d');
        $method = isset($filters['method']) && $filters['method'] !== '' ? (string) $filters['method'] : null;
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = min(max(1, (int) ($filters['per_page'] ?? 15)), 100);

        $excludedInvoiceStatuses = ['void', 'cancelled'];

        /** @var object{count: int|string, subtotal: string|float|null, discount: string|float|null, tax: string|float|null, billed_total: string|float|null, balance_due: string|float|null}|null $invAgg */
        $invAgg = Invoice::query()
            ->whereNotIn('status', $excludedInvoiceStatuses)
            ->whereDate('issued_at', '>=', $dateFrom)
            ->whereDate('issued_at', '<=', $dateTo)
            ->selectRaw('
                COUNT(*) as count,
                COALESCE(SUM(subtotal), 0) as subtotal,
                COALESCE(SUM(discount_amount), 0) as discount,
                COALESCE(SUM(tax_amount), 0) as tax,
                COALESCE(SUM(total), 0) as billed_total,
                COALESCE(SUM(total - paid_amount), 0) as balance_due
            ')
            ->first();

        $succeededStatuses = ['completed', 'succeeded'];

        $paymentBase = Payment::query()
            ->whereHas('invoice', fn (Builder $q) => $q->whereNotIn('status', $excludedInvoiceStatuses))
            ->where('type', 'payment')
            ->whereIn('status', $succeededStatuses)
            ->where('amount', '>', 0)
            ->whereDate('paid_at', '>=', $dateFrom)
            ->whereDate('paid_at', '<=', $dateTo)
            ->when($method !== null, fn (Builder $q) => $q->where('method', $method));

        $grossCollected = (float) (clone $paymentBase)->sum('amount');
        $paymentsCount = (clone $paymentBase)->count();

        $refundsTotal = (float) Payment::query()
            ->whereHas('invoice', fn (Builder $q) => $q->whereNotIn('status', $excludedInvoiceStatuses))
            ->where('type', 'refund')
            ->whereIn('status', $succeededStatuses)
            ->whereDate('paid_at', '>=', $dateFrom)
            ->whereDate('paid_at', '<=', $dateTo)
            ->when($method !== null, fn (Builder $q) => $q->where('method', $method))
            ->sum('amount');

        // Active expenses (exclude voided expenses)
        $expensesTotal = (float) Expense::query()
            ->where('status', '!=', Expense::STATUS_VOIDED)
            ->whereDate('expense_date', '>=', $dateFrom)
            ->whereDate('expense_date', '<=', $dateTo)
            ->sum('amount');
        $netCollected = round($grossCollected - $refundsTotal, 2);
        $netOperatingSurplus = round($netCollected - $expensesTotal, 2);

        $paginator = (clone $paymentBase)
            ->with(['invoice.patient'])
            ->orderByDesc('paid_at')
            ->orderByDesc('id')
            ->paginate($perPage, ['*'], 'page', $page);

        $rows = $paginator->getCollection()->map(fn (Payment $p): array => [
            'payment_id' => $p->id,
            'payment_number' => $p->payment_number,
            'invoice_number' => $p->invoice->invoice_number,
            'patient_name' => $p->invoice->patient->name,
            'method' => $p->method,
            'amount' => number_format((float) $p->amount, 2, '.', ''),
            'paid_at' => $p->paid_at->toIso8601String(),
        ])->values()->all();

        return [
            'filters' => [
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'method' => $method,
            ],
            'totals' => [
                'active_invoices_count' => (int) ($invAgg->count ?? 0),
                'invoiced_subtotal' => number_format((float) ($invAgg->subtotal ?? 0), 2, '.', ''),
                'invoiced_discount' => number_format((float) ($invAgg->discount ?? 0), 2, '.', ''),
                'invoiced_tax' => number_format((float) ($invAgg->tax ?? 0), 2, '.', ''),
                'invoiced_total' => number_format((float) ($invAgg->billed_total ?? 0), 2, '.', ''),
                'outstanding_balance_due' => number_format((float) ($invAgg->balance_due ?? 0), 2, '.', ''),
                'succeeded_payments_count' => $paymentsCount,
                'gross_collected' => number_format($grossCollected, 2, '.', ''),
                'refunds_total' => number_format($refundsTotal, 2, '.', ''),
                'net_collected' => number_format($netCollected, 2, '.', ''),
                'expenses_total' => number_format($expensesTotal, 2, '.', ''),
                'net_operating_surplus' => number_format($netOperatingSurplus, 2, '.', ''),
            ],
            'rows' => $rows,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ];
    }
}