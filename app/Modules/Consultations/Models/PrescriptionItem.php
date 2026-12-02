<?php

declare(strict_types=1);

namespace App\Modules\Consultations\Models;

use App\Shared\Audit\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PrescriptionItem extends Model
{
    use Auditable;

    protected $fillable = [
        'prescription_id',
        'medicine_id',
        'medicine_name_snapshot',
        'dosage',
        'frequency',
        'duration_days',
        'quantity',
        'route',
        'instructions',
    ];

    protected function casts(): array
    {
        return [
            'prescription_id' => 'integer',
            'medicine_id' => 'integer',
            'duration_days' => 'integer',
            'quantity' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Prescription, $this>
     */
    public function prescription(): BelongsTo
    {
        return $this->belongsTo(Prescription::class);
    }

    /**
     * @return BelongsTo<Medicine, $this>
     */
    public function medicine(): BelongsTo
    {
        return $this->belongsTo(Medicine::class);
    }
}
