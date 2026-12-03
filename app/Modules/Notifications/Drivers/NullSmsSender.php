<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Drivers;

use App\Modules\Notifications\Contracts\SmsSenderInterface;
use App\Modules\Notifications\Support\SmsSendResult;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * OQ-08: Null SMS driver used until an external SMS gateway provider is selected.
 */
class NullSmsSender implements SmsSenderInterface
{
    public function send(string $phoneNumber, string $message): SmsSendResult
    {
        $messageId = 'null-sms-'.Str::uuid()->toString();

        Log::info('SMS skipped (null driver active)', [
            'driver' => 'null',
            'message_id' => $messageId,
            'to_last4' => substr(preg_replace('/\D+/', '', $phoneNumber) ?? '', -4),
        ]);

        return new SmsSendResult(
            accepted: true,
            provider: 'null',
            providerMessageId: $messageId,
        );
    }
}
