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

    protected $fillable = [
        'payment_number',
        'invoice_id',
        'recorded_by',
        'idempotency_key',
        'type',
        'amount',
        'method',
        'reference',
        'status',
        'notes',
        'paid_at',
    ];

    protected function casts(): array
    {
        return [
            'invoice_id' => 'integer',
            'recorded_by' => 'integer',
            'amount' => 'decimal:2',
            'paid_at' => 'datetime',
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
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
