<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Models;

use App\Modules\Auth\Models\User;
use App\Shared\Audit\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $admission_id
 * @property int $from_ward_id
 * @property int $from_bed_id
 * @property int $to_ward_id
 * @property int $to_bed_id
 * @property int $transferred_by
 * @property string $reason
 * @property Carbon $transferred_at
 */
class BedTransfer extends Model
{
    use Auditable;

    protected $fillable = [
        'admission_id',
        'from_ward_id',
        'from_bed_id',
        'to_ward_id',
        'to_bed_id',
        'transferred_by',
        'reason',
        'transferred_at',
    ];

    protected function casts(): array
    {
        return [
            'admission_id' => 'integer',
            'from_ward_id' => 'integer',
            'from_bed_id' => 'integer',
            'to_ward_id' => 'integer',
            'to_bed_id' => 'integer',
            'transferred_by' => 'integer',
            'transferred_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Admission, $this>
     */
    public function admission(): BelongsTo
    {
        return $this->belongsTo(Admission::class);
    }

    /**
     * @return BelongsTo<Ward, $this>
     */
    public function fromWard(): BelongsTo
    {
        return $this->belongsTo(Ward::class, 'from_ward_id');
    }

    /**
     * @return BelongsTo<Bed, $this>
     */
    public function fromBed(): BelongsTo
    {
        return $this->belongsTo(Bed::class, 'from_bed_id');
    }

    /**
     * @return BelongsTo<Ward, $this>
     */
    public function toWard(): BelongsTo
    {
        return $this->belongsTo(Ward::class, 'to_ward_id');
    }

    /**
     * @return BelongsTo<Bed, $this>
     */
    public function toBed(): BelongsTo
    {
        return $this->belongsTo(Bed::class, 'to_bed_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function transferrer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'transferred_by');
    }
}
