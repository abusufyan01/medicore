<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Modules\Auth\Models\User;
use App\Modules\Billing\Http\Requests\CancelInvoiceRequest;
use App\Modules\Billing\Http\Requests\StoreInvoiceRequest;
use App\Modules\Billing\Http\Requests\UpdateInvoiceRequest;
use App\Modules\Billing\Http\Resources\InvoiceResource;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Services\InvoiceService;
use App\Shared\Support\Http\ApiResponse;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InvoiceController
{
    use AuthorizesRequests;

    public function __construct(
        private readonly InvoiceService $invoiceService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Invoice::class);

        /** @var User $actor */
        $actor = $request->user();
        /** @var array{q?: string, status?: string, patient_id?: int|string, per_page?: int|string} $filters */
        $filters = $request->only(['q', 'status', 'patient_id', 'per_page']);

        $paginator = $this->invoiceService->paginateForUser($actor, $filters);

        return ApiResponse::paginated($paginator, InvoiceResource::class);
    }

    public function store(StoreInvoiceRequest $request): JsonResponse
    {
        $this->authorize('create', Invoice::class);

        /** @var User $actor */
        $actor = $request->user();
        /** @var array{patient_id: int, appointment_id?: int|null, admission_id?: int|null, discount_amount?: float|int|string, notes?: string|null, issue_immediately?: bool, items: list<array{service_id?: int|null, description?: string, quantity: int, unit_price?: float|int|string, discount_amount?: float|int|string, tax_rate?: float|int|string}>} $validated */
        $validated = $request->validated();

        $invoice = $this->invoiceService->create($validated, $actor);

        return ApiResponse::created(new InvoiceResource($invoice));
    }

    public function show(Invoice $invoice): JsonResponse
    {
        $this->authorize('view', $invoice);
        $invoice->load(['patient', 'items', 'payments']);

        return ApiResponse::success(new InvoiceResource($invoice));
    }

    public function update(UpdateInvoiceRequest $request, Invoice $invoice): JsonResponse
    {
        $this->authorize('update', $invoice);

        /** @var User $actor */
        $actor = $request->user();

        /** @var array{discount_amount?: float|int|string, notes?: string|null, items?: list<array{service_id?: int|null, description?: string, quantity: int, unit_price?: float|int|string, discount_amount?: float|int|string, tax_rate?: float|int|string}>} $validated */
        $validated = $request->validated();

        $updated = $this->invoiceService->updateDraft($invoice, $validated, $actor);

        return ApiResponse::success(new InvoiceResource($updated));
    }

    public function issue(Invoice $invoice): JsonResponse
    {
        $this->authorize('issue', $invoice);

        $issued = $this->invoiceService->issue($invoice);

        return ApiResponse::success(new InvoiceResource($issued));
    }

    public function cancel(CancelInvoiceRequest $request, Invoice $invoice): JsonResponse
    {
        $this->authorize('cancel', $invoice);

        /** @var string|null $reason */
        $reason = $request->validated('reason');

        $cancelled = $this->invoiceService->cancel($invoice, $reason);

        return ApiResponse::success(new InvoiceResource($cancelled));
    }
}
