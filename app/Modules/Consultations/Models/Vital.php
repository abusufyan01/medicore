<?php

declare(strict_types=1);

namespace App\Modules\Consultations\Models;

use App\Shared\Audit\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Vital extends Model
{
    use Auditable;

    protected $fillable = [
        'consultation_id',
        'patient_id',
        'recorded_by',
        'systolic_bp',
        'diastolic_bp',
        'pulse_bpm',
        'temperature_c',
        'respiratory_rate',
        'spo2_percent',
        'weight_kg',
        'height_cm',
    ];

    protected function casts(): array
    {
        return [
            'consultation_id' => 'integer',
            'patient_id' => 'integer',
            'recorded_by' => 'integer',
            'systolic_bp' => 'integer',
            'diastolic_bp' => 'integer',
            'pulse_bpm' => 'integer',
            'temperature_c' => 'decimal:1',
            'respiratory_rate' => 'integer',
            'spo2_percent' => 'integer',
            'weight_kg' => 'decimal:2',
            'height_cm' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<Consultation, $this>
     */
    public function consultation(): BelongsTo
    {
        return $this->belongsTo(Consultation::class);
    }
}
