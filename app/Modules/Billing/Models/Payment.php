<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use App\Modules\Auth\Models\User;
use App\Shared\Audit\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $payment_number
 * @property int $invoice_id
 * @property int $recorded_by
 * @property string $idempotency_key
 * @property string $type
 * @property string $amount
 * @property string $method
 * @property string|null $reference
 * @property string $status
 * @property string|null $notes
 * @property Carbon $paid_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Payment extends Model
{
    use Auditable;

    public const TYPE_PAYMENT = 'payment';

    public const TYPE_REFUND = 'refund';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_PENDING_APPROVAL = 'pending_approval';

    public const STATUS_REJECTED = 'rejected';

    protected $fillable = [
        'payment_number',
        'invoice_id',
        'original_payment_id',
        'recorded_by',
        'approved_by',
        'idempotency_key',
        'type',
        'amount',
        'gateway',
        'method',
        'reference',
        'status',
        'notes',
        'paid_at',
        'approved_at',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'invoice_id' => 'integer',
        'original_payment_id' => 'integer',
        'recorded_by' => 'integer',
        'approved_by' => 'integer',
        'amount' => 'decimal:2',
        'paid_at' => 'datetime',
        'approved_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<Invoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function refunds(): HasMany
    {
        return $this->hasMany(self::class, 'original_payment_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
