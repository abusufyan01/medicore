<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Models;

use App\Shared\Audit\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string $type
 * @property string|null $floor
 * @property string $daily_rate
 * @property string|null $description
 * @property bool $is_active
 * @property-read int|null $available_beds_count
 */
class Ward extends Model
{
    use Auditable, SoftDeletes;

    public const TYPE_GENERAL = 'general';

    public const TYPE_SEMI_PRIVATE = 'semi_private';

    public const TYPE_PRIVATE = 'private';

    public const TYPE_ICU = 'icu';

    public const TYPE_PEDIATRIC = 'pediatric';

    public const TYPE_MATERNITY = 'maternity';

    public const TYPE_EMERGENCY = 'emergency';

    /** @var list<string> */
    public const TYPES = [
        self::TYPE_GENERAL,
        self::TYPE_SEMI_PRIVATE,
        self::TYPE_PRIVATE,
        self::TYPE_ICU,
        self::TYPE_PEDIATRIC,
        self::TYPE_MATERNITY,
        self::TYPE_EMERGENCY,
    ];

    protected $fillable = [
        'code',
        'name',
        'type',
        'floor',
        'daily_rate',
        'description',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'daily_rate' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<Bed, $this>
     */
    public function beds(): HasMany
    {
        return $this->hasMany(Bed::class)->orderBy('bed_number');
    }
}
