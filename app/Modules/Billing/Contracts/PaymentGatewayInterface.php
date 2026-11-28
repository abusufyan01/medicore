<?php

declare(strict_types=1);

namespace App\Modules\Billing\Contracts;

use App\Modules\Billing\Models\Invoice;

interface PaymentGatewayInterface
{
    public function gatewayName(): string;

    /**
     * Build checkout session details for redirecting or rendering a payment widget.
     *
     * @return array{checkout_url: string, session_token: string, expires_at: string}
     */
    public function initiateCheckout(
        Invoice $invoice,
        string $intentReference,
        float $amount,
        string $currency,
        string $returnUrl
    ): array;

    /**
     * Verify the cryptographic signature attached to the incoming webhook request.
     */
    public function verifyWebhookSignature(string $rawPayload, string $signature): bool;

    /**
     * Normalize the gateway's webhook JSON payload into a standard structure.
     *
     * @param  array<string, mixed>  $payload
     * @return array{intent_reference: string, reference: string, status: 'succeeded'|'failed', amount: float}
     */
    public function parseWebhookPayload(array $payload): array;
}
