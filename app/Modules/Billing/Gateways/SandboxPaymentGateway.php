<?php

declare(strict_types=1);

namespace App\Modules\Billing\Gateways;

use App\Modules\Billing\Contracts\PaymentGatewayInterface;
use App\Modules\Billing\Models\Invoice;
use App\Shared\Exceptions\DomainException;
use App\Shared\Exceptions\ErrorCode;

class SandboxPaymentGateway implements PaymentGatewayInterface
{
    public function gatewayName(): string
    {
        return 'sandbox';
    }

    public function initiateCheckout(
        Invoice $invoice,
        string $intentReference,
        float $amount,
        string $currency,
        string $returnUrl
    ): array {
        $baseUrl = rtrim((string) config('app.url', 'http://localhost:8000'), '/');
        $sessionToken = hash('sha256', $intentReference.'|'.$invoice->invoice_number.'|'.$amount);

        $query = http_build_query([
            'intent' => $intentReference,
            'invoice' => $invoice->invoice_number,
            'amount' => number_format($amount, 2, '.', ''),
            'currency' => $currency,
            'return_url' => $returnUrl,
        ]);

        return [
            'checkout_url' => "{$baseUrl}/sandbox-checkout?{$query}",
            'session_token' => $sessionToken,
            'expires_at' => now()->addMinutes(30)->toIso8601String(),
        ];
    }

    public function verifyWebhookSignature(string $rawPayload, string $signature): bool
    {
        $cleanSignature = trim($signature);
        if ($cleanSignature === '') {
            return false;
        }

        $secret = (string) config('hms.online_payments.sandbox_secret', '');
        if ($secret === '') {
            return false;
        }

        $expected = hash_hmac('sha256', $rawPayload, $secret);

        return hash_equals($expected, $cleanSignature);
    }

    public function parseWebhookPayload(array $payload): array
    {
        $intentReference = isset($payload['intent_reference']) && is_string($payload['intent_reference'])
            ? trim($payload['intent_reference'])
            : '';
        $reference = isset($payload['reference']) && is_string($payload['reference'])
            ? trim($payload['reference'])
            : '';
        $rawStatus = isset($payload['status']) && is_string($payload['status'])
            ? strtolower(trim($payload['status']))
            : '';
        $amount = isset($payload['amount']) && is_numeric($payload['amount'])
            ? round((float) $payload['amount'], 2)
            : 0.0;

        if ($intentReference === '' || $reference === '' || ! in_array($rawStatus, ['succeeded', 'failed'], true) || $amount <= 0.0) {
            throw new DomainException(
                ErrorCode::ValidationFailed,
                'Malformed sandbox payment webhook payload.'
            );
        }

        return [
            'intent_reference' => $intentReference,
            'reference' => $reference,
            'status' => $rawStatus,
            'amount' => $amount,
        ];
    }
}
