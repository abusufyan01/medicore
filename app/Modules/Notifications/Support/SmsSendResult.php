<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Support;

readonly class SmsSendResult
{
    public function __construct(
        public bool $accepted,
        public string $provider,
        public ?string $providerMessageId = null,
        public ?string $errorMessage = null,
    ) {}
}
