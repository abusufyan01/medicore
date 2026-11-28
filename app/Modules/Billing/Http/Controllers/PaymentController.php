<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Modules\Auth\Models\User;
use App\Modules\Billing\Http\Requests\StorePaymentRequest;
use App\Modules\Billing\Http\Resources\InvoiceResource;
use App\Modules\Billing\Http\Resources\PaymentResource;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Services\PaymentService;
use App\Shared\Support\Http\ApiResponse;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;

class PaymentController
{
    use AuthorizesRequests;

    public function __construct(
        private readonly PaymentService $paymentService,
    ) {}

    public function index(Invoice $invoice): JsonResponse
    {
        $this->authorize('view', $invoice);

        return ApiResponse::success(
            PaymentResource::collection($invoice->payments()->get())
        );
    }

    public function store(StorePaymentRequest $request, Invoice $invoice): JsonResponse
    {
        $this->authorize('recordPayment', $invoice);

        /** @var User $actor */
        $actor = $request->user();
        $idempotencyKey = (string) $request->header('Idempotency-Key', '');

        /** @var array{type?: string, amount: float|int|string, method: string, reference?: string|null, notes?: string|null} $validated */
        $validated = $request->validated();

        $result = $this->paymentService->record($invoice, $idempotencyKey, $validated, $actor);

        $payload = [
            'payment' => new PaymentResource($result['payment']),
            'invoice' => new InvoiceResource($result['invoice']),
        ];

        return $result['replayed']
            ? ApiResponse::success($payload)
            : ApiResponse::created($payload);
    }
}
