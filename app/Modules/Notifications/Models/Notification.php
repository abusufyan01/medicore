<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Models;

use App\Modules\Auth\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int|null $user_id
 * @property string $event_key
 * @property string $channel
 * @property string|null $recipient_email
 * @property string|null $recipient_phone
 * @property string $subject
 * @property string $body
 * @property string $status
 * @property string|null $notifiable_type
 * @property int|null $notifiable_id
 * @property int $attempts
 * @property Carbon|null $sent_at
 * @property Carbon|null $read_at
 * @property string|null $error_message
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Notification extends Model
{
    public const STATUS_QUEUED = 'queued';

    public const STATUS_SENT = 'sent';

    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'user_id',
        'event_key',
        'channel',
        'recipient_email',
        'subject',
        'body',
        'status',
        'notifiable_type',
        'notifiable_id',
        'attempts',
        'sent_at',
        'error_message',
        'read_at',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'notifiable_id' => 'integer',
            'attempts' => 'integer',
            'sent_at' => 'datetime',
            'read_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function notifiable(): MorphTo
    {
        return $this->morphTo();
    }

    public function isRead(): bool
    {
        return $this->read_at !== null;
    }
}
