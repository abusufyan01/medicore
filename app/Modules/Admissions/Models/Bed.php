<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Models;

use App\Shared\Audit\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property int $ward_id
 * @property string $bed_number
 * @property string $status
 * @property string|null $notes
 * @property bool $is_active
 */
class Bed extends Model
{
    use Auditable, SoftDeletes;

    public const STATUS_AVAILABLE = 'available';

    public const STATUS_OCCUPIED = 'occupied';

    public const STATUS_MAINTENANCE = 'maintenance';

    public const STATUS_RESERVED = 'reserved';

    /** @var list<string> */
    public const STATUSES = [
        self::STATUS_AVAILABLE,
        self::STATUS_OCCUPIED,
        self::STATUS_MAINTENANCE,
        self::STATUS_RESERVED,
    ];

    protected $fillable = [
        'ward_id',
        'bed_number',
        'status',
        'notes',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'ward_id' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Ward, $this>
     */
    public function ward(): BelongsTo
    {
        return $this->belongsTo(Ward::class);
    }
}
