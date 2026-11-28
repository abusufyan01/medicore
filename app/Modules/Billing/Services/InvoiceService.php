<?php

declare(strict_types=1);

namespace App\Modules\Billing\Services;

use App\Modules\Auth\Models\User;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Service;
use App\Modules\Settings\Services\SettingsService;
use App\Shared\Exceptions\DomainException;
use App\Shared\Exceptions\ErrorCode;
use App\Shared\Sequences\SequenceGenerator;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class InvoiceService
{
    public function __construct(
        private readonly InvoiceCalculator $calculator,
        private readonly SequenceGenerator $sequenceGenerator,
        private readonly SettingsService $settingsService,
    ) {}

    /**
     * @param  array{q?: string, status?: string, patient_id?: int|string, per_page?: int|string}  $filters
     * @return LengthAwarePaginator<int, Invoice>
     */
    public function paginateForUser(User $actor, array $filters): LengthAwarePaginator
    {
        $perPage = min(max((int) ($filters['per_page'] ?? 15), 1), 100);

        $query = Invoice::query()->with(['patient', 'items']);

        if (! $actor->hasRole('admin') && ! $actor->hasRole('accountant') && ! $actor->hasRole('receptionist')) {
            if ($actor->hasRole('patient')) {
                $query->whereHas('patient', fn (Builder $p) => $p->where('user_id', $actor->id));
            } else {
                $query->whereRaw('1 = 0');
            }
        }

        $query->when(
            isset($filters['q']) && trim((string) $filters['q']) !== '',
            function (Builder $q) use ($filters): void {
                $term = '%'.trim((string) $filters['q']).'%';
                $q->where(function (Builder $sub) use ($term): void {
                    $sub->where('invoice_number', 'like', $term)
                        ->orWhereHas('patient', fn (Builder $p) => $p->where('name', 'like', $term)->orWhere('patient_number', 'like', $term));
                });
            }
        )->when(
            isset($filters['status']) && $filters['status'] !== '',
            fn (Builder $q) => $q->where('status', (string) $filters['status'])
        )->when(
            isset($filters['patient_id']) && $filters['patient_id'] !== '',
            fn (Builder $q) => $q->where('patient_id', (int) $filters['patient_id'])
        );

        return $query->orderByDesc('id')->paginate($perPage);
    }

    /**
     * @param  array{
     *   patient_id: int,
     *   appointment_id?: int|null,
     *   admission_id?: int|null,
     *   discount_amount?: float|int|string,
     *   notes?: string|null,
     *   issue_immediately?: bool,
     *   items: list<array{service_id?: int|null, description?: string, quantity: int, unit_price?: float|int|string, discount_amount?: float|int|string, tax_rate?: float|int|string}>
     * }  $data
     */
    public function create(array $data, User $actor): Invoice
    {
        return DB::transaction(function () use ($data, $actor): Invoice {
            $hydratedItems = $this->hydrateItemsFromCatalog($data['items']);
            $invoiceDiscount = (float) ($data['discount_amount'] ?? 0.0);
            $computed = $this->calculator->calculate($hydratedItems, $invoiceDiscount);

            $this->enforceDiscountLimit((float) $computed['discount_amount'], $actor);

            $issueNow = filter_var($data['issue_immediately'] ?? false, FILTER_VALIDATE_BOOLEAN);

            $invoice = Invoice::create([
                'invoice_number' => $this->sequenceGenerator->next('invoice'),
                'patient_id' => (int) $data['patient_id'],
                'appointment_id' => $data['appointment_id'] ?? null,
                'admission_id' => $data['admission_id'] ?? null,
                'created_by' => $actor->id,
                'status' => $issueNow ? Invoice::STATUS_ISSUED : Invoice::STATUS_DRAFT,
                'subtotal' => $computed['subtotal'],
                'discount_amount' => $computed['discount_amount'],
                'tax_amount' => $computed['tax_amount'],
                'total' => $computed['total'],
                'paid_amount' => '0.00',
                'notes' => isset($data['notes']) ? trim((string) $data['notes']) : null,
                'issued_at' => $issueNow ? now() : null,
            ]);

            foreach ($computed['items'] as $line) {
                $invoice->items()->create($line);
            }

            return $invoice->load(['patient', 'items']);
        });
    }

    /**
     * BR-BIL-03: Only draft invoices can be modified.
     *
     * @param  array{
     *   discount_amount?: float|int|string,
     *   notes?: string|null,
     *   items?: list<array{service_id?: int|null, description?: string, quantity: int, unit_price?: float|int|string, discount_amount?: float|int|string, tax_rate?: float|int|string}>
     * }  $data
     */
    public function updateDraft(Invoice $invoice, array $data, User $actor): Invoice
    {
        return DB::transaction(function () use ($invoice, $data, $actor): Invoice {
            /** @var Invoice $locked */
            $locked = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isDraft()) {
                throw new DomainException(
                    ErrorCode::InvalidState,
                    'Issued or finalized invoices are locked and cannot be edited.'
                );
            }

            if (array_key_exists('notes', $data)) {
                $locked->notes = $data['notes'] !== null ? trim((string) $data['notes']) : null;
            }

            if (isset($data['items'])) {
                $hydratedItems = $this->hydrateItemsFromCatalog($data['items']);
                $invoiceDiscount = array_key_exists('discount_amount', $data)
                    ? (float) $data['discount_amount']
                    : 0.0;

                $computed = $this->calculator->calculate($hydratedItems, $invoiceDiscount);
                $this->enforceDiscountLimit((float) $computed['discount_amount'], $actor);

                $locked->items()->delete();
                foreach ($computed['items'] as $line) {
                    $locked->items()->create($line);
                }

                $locked->subtotal = $computed['subtotal'];
                $locked->discount_amount = $computed['discount_amount'];
                $locked->tax_amount = $computed['tax_amount'];
                $locked->total = $computed['total'];
            } elseif (array_key_exists('discount_amount', $data)) {
                /** @var list<array{service_id: int|null, description: string, quantity: int, unit_price: string, discount_amount: string, tax_rate: string}> $existing */
                $existing = $locked->items->map(fn ($i): array => [
                    'service_id' => $i->service_id,
                    'description' => $i->description,
                    'quantity' => $i->quantity,
                    'unit_price' => $i->unit_price,
                    'discount_amount' => $i->discount_amount,
                    'tax_rate' => $i->tax_rate,
                ])->all();

                $computed = $this->calculator->calculate($existing, (float) $data['discount_amount']);
                $this->enforceDiscountLimit((float) $computed['discount_amount'], $actor);

                $locked->discount_amount = $computed['discount_amount'];
                $locked->tax_amount = $computed['tax_amount'];
                $locked->total = $computed['total'];
            }

            $locked->save();

            return $locked->load(['patient', 'items']);
        });
    }

    public function issue(Invoice $invoice): Invoice
    {
        return DB::transaction(function () use ($invoice): Invoice {
            /** @var Invoice $locked */
            $locked = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isDraft()) {
                throw new DomainException(
                    ErrorCode::InvalidState,
                    'Only draft invoices can be issued.'
                );
            }

            if ($locked->items()->count() === 0) {
                throw new DomainException(
                    ErrorCode::InvalidState,
                    'Cannot issue an invoice without line items.'
                );
            }

            $locked->status = Invoice::STATUS_ISSUED;
            $locked->issued_at = now();
            $locked->save();

            return $locked->load(['patient', 'items']);
        });
    }

    public function cancel(Invoice $invoice, ?string $reason = null): Invoice
    {
        return DB::transaction(function () use ($invoice, $reason): Invoice {
            /** @var Invoice $locked */
            $locked = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === Invoice::STATUS_CANCELLED) {
                throw new DomainException(
                    ErrorCode::InvalidState,
                    'This invoice is already cancelled.'
                );
            }

            if ((float) $locked->paid_amount > 0.0) {
                throw new DomainException(
                    ErrorCode::InvalidState,
                    'Cannot cancel an invoice that has recorded payments.'
                );
            }

            $locked->status = Invoice::STATUS_CANCELLED;
            $locked->cancelled_at = now();
            $locked->cancellation_reason = $reason !== null ? trim($reason) : null;
            $locked->save();

            return $locked->load(['patient', 'items']);
        });
    }

    private function enforceDiscountLimit(float $discountAmount, User $actor): void
    {
        if ($actor->hasRole('admin')) {
            return;
        }

        $limit = $this->settingsService->getFloat('billing.discount_approval_limit', 1000.0);

        if ($discountAmount > $limit) {
            throw new DomainException(
                ErrorCode::Forbidden,
                "Discount amount ({$discountAmount}) exceeds the staff limit ({$limit}) and requires Administrator approval."
            );
        }
    }

    /**
     * Resolve default description, unit_price, and tax_rate from Service catalog when service_id is provided.
     *
     * @param  list<array{service_id?: int|null, description?: string, quantity: int, unit_price?: float|int|string, discount_amount?: float|int|string, tax_rate?: float|int|string}>  $items
     * @return list<array{service_id: int|null, description: string, quantity: int, unit_price: float|int|string, discount_amount: float|int|string, tax_rate: float|int|string}>
     */
    private function hydrateItemsFromCatalog(array $items): array
    {
        $resolved = [];

        foreach ($items as $item) {
            $service = null;
            if (isset($item['service_id'])) {
                /** @var Service|null $service */
                $service = Service::find((int) $item['service_id']);
            }

            $description = isset($item['description']) && trim($item['description']) !== ''
                ? trim($item['description'])
                : ($service->name ?? 'Medical Service');

            $unitPrice = $item['unit_price'] ?? ($service !== null ? $service->price : 0.0);
            $taxRate = $item['tax_rate'] ?? ($service !== null ? $service->tax_rate : 0.0);

            $resolved[] = [
                'service_id' => $service?->id,
                'description' => $description,
                'quantity' => (int) $item['quantity'],
                'unit_price' => $unitPrice,
                'discount_amount' => $item['discount_amount'] ?? 0.0,
                'tax_rate' => $taxRate,
            ];
        }

        return $resolved;
    }
}
