<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Modules\Billing\Services\OnlinePaymentService;
use App\Shared\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentWebhookController
{
    public function __construct(
        private readonly OnlinePaymentService $onlinePaymentService,
    ) {}

    public function handle(Request $request, string $gateway): JsonResponse
    {
        $rawPayload = $request->getContent();
        $signature = (string) $request->header('X-Webhook-Signature', '');

        /** @var array<string, mixed> $decoded */
        $decoded = $request->all();

        $result = $this->onlinePaymentService->handleWebhook($gateway, $rawPayload, $signature, $decoded);

        return ApiResponse::success($result);
    }
}
