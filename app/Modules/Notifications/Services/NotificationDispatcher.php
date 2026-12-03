<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Services;

use App\Modules\Notifications\Contracts\SmsSenderInterface;
use App\Modules\Notifications\Jobs\SendNotificationEmailJob;
use App\Modules\Notifications\Models\Notification;
use Illuminate\Database\Eloquent\Model;

class NotificationDispatcher
{
    public function queueEmail(
        string $eventKey,
        string $recipientEmail,
        string $subject,
        string $body,
        ?int $userId = null,
        ?Model $notifiable = null,
    ): ?Notification {
        $email = trim($recipientEmail);
        if ($email === '') {
            return null;
        }

        $notification = Notification::create([
            'user_id' => $userId,
            'event_key' => $eventKey,
            'channel' => 'email',
            'recipient_email' => $email,
            'subject' => $subject,
            'body' => $body,
            'status' => Notification::STATUS_QUEUED,
            'notifiable_type' => $notifiable?->getMorphClass(),
            'notifiable_id' => $notifiable?->getKey(),
        ]);

        SendNotificationEmailJob::dispatch($notification->id)->afterCommit();

        return $notification;
    }

    public function sendSms(
        SmsSenderInterface $smsSender,
        string $eventKey,
        string $recipientPhone,
        string $message,
        ?int $userId = null,
        ?Model $notifiable = null,
    ): ?Notification {
        $phone = trim($recipientPhone);
        if ($phone === '') {
            return null;
        }

        $result = $smsSender->send($phone, $message);

        return Notification::create([
            'user_id' => $userId,
            'event_key' => $eventKey,
            'channel' => 'sms',
            'recipient_email' => null,
            'recipient_phone' => $phone,
            'subject' => 'SMS Reminder',
            'body' => $message,
            'status' => $result->accepted ? Notification::STATUS_SENT : Notification::STATUS_FAILED,
            'notifiable_type' => $notifiable?->getMorphClass(),
            'notifiable_id' => $notifiable?->getKey(),
            'attempts' => 1,
            'sent_at' => $result->accepted ? now() : null,
            'error_message' => $result->errorMessage,
        ]);
    }
}
