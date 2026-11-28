<?php

declare(strict_types=1);

namespace App\Modules\Billing\Gateways;

use App\Modules\Billing\Contracts\PaymentGatewayInterface;
use App\Shared\Exceptions\DomainException;
use App\Shared\Exceptions\ErrorCode;

class PaymentGatewayManager
{
    public function __construct(
        private readonly SandboxPaymentGateway $sandboxGateway,
    ) {}

    public function driver(?string $gateway = null): PaymentGatewayInterface
    {
        $name = strtolower(trim($gateway ?? (string) config('hms.online_payments.default_gateway', 'sandbox')));

        return match ($name) {
            'sandbox' => $this->sandboxGateway,
            default => throw new DomainException(
                ErrorCode::ValidationFailed,
                "Unsupported payment gateway: {$name}."
            ),
        };
    }
}
