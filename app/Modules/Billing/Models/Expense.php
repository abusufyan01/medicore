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
 * @property string $expense_number
 * @property int $category_id
 * @property int $recorded_by
 * @property int|null $voided_by
 * @property string $title
 * @property string|null $vendor_name
 * @property string $amount
 * @property Carbon $expense_date
 * @property string $payment_method
 * @property string|null $reference
 * @property string $status
 * @property string|null $notes
 * @property string|null $attachment_path
 * @property string|null $attachment_original_name
 * @property string|null $attachment_mime
 * @property Carbon|null $voided_at
 * @property string|null $void_reason
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Expense extends Model
{
    use Auditable;

    public const STATUS_RECORDED = 'recorded';

    public const STATUS_VOIDED = 'voided';

    protected $fillable = [
        'expense_number',
        'category_id',
        'recorded_by',
        'voided_by',
        'title',
        'vendor_name',
        'amount',
        'expense_date',
        'payment_method',
        'reference',
        'status',
        'notes',
        'attachment_path',
        'attachment_original_name',
        'attachment_mime',
        'voided_at',
        'void_reason',
    ];

    protected function casts(): array
    {
        return [
            'category_id' => 'integer',
            'recorded_by' => 'integer',
            'voided_by' => 'integer',
            'amount' => 'decimal:2',
            'expense_date' => 'date',
            'voided_at' => 'datetime',
        ];
    }

    public function isVoided(): bool
    {
        return $this->status === self::STATUS_VOIDED;
    }

    /**
     * @return BelongsTo<ExpenseCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'category_id');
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
    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }
}
