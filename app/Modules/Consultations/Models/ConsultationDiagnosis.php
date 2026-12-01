<?php

declare(strict_types=1);

namespace App\Modules\Consultations\Models;

use App\Shared\Audit\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConsultationDiagnosis extends Model
{
    use Auditable;

    protected $fillable = [
        'consultation_id',
        'diagnosis_id',
        'type',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'consultation_id' => 'integer',
            'diagnosis_id' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Consultation, $this>
     */
    public function consultation(): BelongsTo
    {
        return $this->belongsTo(Consultation::class);
    }

    /**
     * @return BelongsTo<Diagnosis, $this>
     */
    public function diagnosis(): BelongsTo
    {
        return $this->belongsTo(Diagnosis::class);
    }
}
