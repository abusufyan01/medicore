<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use App\Modules\Auth\Models\User;
use App\Shared\Audit\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $intent_reference
 * @property int $invoice_id
 * @property int $initiated_by
 * @property string $gateway
 * @property string|null $gateway_reference
 * @property string $amount
 * @property string $currency
 * @property string $status
 * @property string $checkout_url
 * @property Carbon|null $completed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class OnlinePaymentIntent extends Model
{
    use Auditable;

    public const STATUS_PENDING = 'pending';

    public const STATUS_SUCCEEDED = 'succeeded';

    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'intent_reference',
        'invoice_id',
        'initiated_by',
        'gateway',
        'gateway_reference',
        'amount',
        'currency',
        'status',
        'checkout_url',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'invoice_id' => 'integer',
            'initiated_by' => 'integer',
            'amount' => 'decimal:2',
            'completed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Invoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function initiator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'initiated_by');
    }
}
