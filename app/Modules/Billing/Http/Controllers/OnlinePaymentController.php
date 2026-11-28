<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Modules\Auth\Models\User;
use App\Modules\Billing\Http\Requests\InitiateOnlinePaymentRequest;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Services\OnlinePaymentService;
use App\Shared\Support\Http\ApiResponse;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;

class OnlinePaymentController
{
    use AuthorizesRequests;

    public function __construct(
        private readonly OnlinePaymentService $onlinePaymentService,
    ) {}

    public function initiate(InitiateOnlinePaymentRequest $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        /** @var Invoice $invoice */
        $invoice = Invoice::with('patient')->findOrFail((int) $request->validated('invoice_id'));

        // Patients can pay their own invoice; staff require payments.create
        if ($actor->hasRole('patient') && ! $actor->hasRole('admin')) {
            $this->authorize('view', $invoice);
        } else {
            $this->authorize('recordPayment', $invoice);
        }

        $amount = $request->validated('amount') !== null ? (float) $request->validated('amount') : null;
        /** @var string|null $gateway */
        $gateway = $request->validated('gateway');
        /** @var string|null $returnUrl */
        $returnUrl = $request->validated('return_url');

        $result = $this->onlinePaymentService->initiate($invoice, $actor, $amount, $gateway, $returnUrl);

        return ApiResponse::created([
            'intent_reference' => $result['intent']->intent_reference,
            'invoice_id' => $result['intent']->invoice_id,
            'gateway' => $result['intent']->gateway,
            'amount' => $result['intent']->amount,
            'currency' => $result['intent']->currency,
            'status' => $result['intent']->status,
            'checkout' => $result['checkout'],
        ]);
    }
}
