<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Services;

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
}
