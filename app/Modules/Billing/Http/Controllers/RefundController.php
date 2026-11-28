<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Modules\Auth\Models\User;
use App\Modules\Billing\Http\Requests\StoreRefundRequest;
use App\Modules\Billing\Http\Resources\InvoiceResource;
use App\Modules\Billing\Http\Resources\PaymentResource;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Services\RefundService;
use App\Shared\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RefundController
{
    public function __construct(
        private readonly RefundService $refundService,
    ) {}

    public function store(StoreRefundRequest $request, Payment $payment): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $idempotencyKey = (string) $request->header('Idempotency-Key', '');

        /** @var array{amount: float|int|string, method?: string, reference?: string|null, notes: string} $validated */
        $validated = $request->validated();

        $result = $this->refundService->requestRefund($payment, $idempotencyKey, $validated, $actor);

        $payload = [
            'refund' => new PaymentResource($result['refund']),
            'invoice' => new InvoiceResource($result['invoice']),
        ];

        return $result['replayed']
            ? ApiResponse::success($payload)
            : ApiResponse::created($payload);
    }

    public function approve(Request $request, Payment $payment): JsonResponse
    {
        /** @var User $approver */
        $approver = $request->user();

        $result = $this->refundService->approveRefund($payment, $approver);

        return ApiResponse::success([
            'refund' => new PaymentResource($result['refund']),
            'invoice' => new InvoiceResource($result['invoice']),
        ]);
    }
}
