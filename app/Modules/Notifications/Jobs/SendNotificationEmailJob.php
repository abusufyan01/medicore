<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Jobs;

use App\Modules\Notifications\Mail\TransactionalHospitalMail;
use App\Modules\Notifications\Models\Notification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;
use Throwable;

class SendNotificationEmailJob implements ShouldQueue
{
    use Queueable;

    /**
     * Retry 3 times on failure.
     */
    public int $tries = 3;

    /**
     * Exponential backoff intervals in seconds (10s, 60s, 300s).
     *
     * @var list<int>
     */
    public array $backoff = [10, 60, 300];

    public function __construct(
        public readonly int $notificationId,
    ) {}

    public function handle(): void
    {
        /** @var Notification|null $notification */
        $notification = Notification::find($this->notificationId);
        if ($notification === null || $notification->status === Notification::STATUS_SENT) {
            return;
        }

        $notification->increment('attempts');

        Mail::to($notification->recipient_email)->send(
            new TransactionalHospitalMail(
                $notification->subject,
                $notification->body,
                $notification->event_key,
            )
        );

        $notification->update([
            'status' => Notification::STATUS_SENT,
            'sent_at' => now(),
            'error_message' => null,
        ]);
    }

    public function failed(?Throwable $exception): void
    {
        Notification::whereKey($this->notificationId)->update([
            'status' => Notification::STATUS_FAILED,
            'error_message' => $exception?->getMessage() ?? 'Unknown delivery failure',
        ]);
    }
}
