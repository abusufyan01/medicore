<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Contracts;

use App\Modules\Notifications\Support\SmsSendResult;

interface SmsSenderInterface
{
    /**
     * Send an operational SMS message to a recipient phone number.
     * Implementations must never log or transmit clinical/medical details.
     */
    public function send(string $phoneNumber, string $message): SmsSendResult;
}
