<?php

declare(strict_types=1);

namespace App\Modules\Consultations\Models;

use App\Modules\Doctors\Models\Doctor;
use App\Modules\Patients\Models\Patient;
use App\Shared\Audit\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $record_number
 * @property int $patient_id
 * @property int $doctor_id
 * @property int|null $consultation_id
 * @property string $category
 * @property string $title
 * @property string|null $description
 * @property Carbon|null $recorded_date
 * @property string|null $severity
 * @property array<string, mixed>|null $metadata
 */
class MedicalRecord extends Model
{
    use Auditable, SoftDeletes;

    public const CATEGORY_ALLERGY = 'allergy';

    public const CATEGORY_CHRONIC_CONDITION = 'chronic_condition';

    public const CATEGORY_SURGERY = 'surgery';

    public const CATEGORY_FAMILY_HISTORY = 'family_history';

    public const CATEGORY_IMMUNISATION = 'immunisation';

    public const CATEGORY_NOTE = 'note';

    /** @var list<string> */
    public const CATEGORIES = [
        self::CATEGORY_ALLERGY,
        self::CATEGORY_CHRONIC_CONDITION,
        self::CATEGORY_SURGERY,
        self::CATEGORY_FAMILY_HISTORY,
        self::CATEGORY_IMMUNISATION,
        self::CATEGORY_NOTE,
    ];

    protected $fillable = [
        'record_number',
        'patient_id',
        'doctor_id',
        'consultation_id',
        'category',
        'title',
        'description',
        'recorded_date',
        'severity',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'patient_id' => 'integer',
            'doctor_id' => 'integer',
            'consultation_id' => 'integer',
            'recorded_date' => 'date',
            'metadata' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Patient, $this>
     */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    /**
     * @return BelongsTo<Doctor, $this>
     */
    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class);
    }

    /**
     * @return BelongsTo<Consultation, $this>
     */
    public function consultation(): BelongsTo
    {
        return $this->belongsTo(Consultation::class);
    }

    /**
     * @return HasMany<MedicalRecordAttachment, $this>
     */
    public function attachments(): HasMany
    {
        return $this->hasMany(MedicalRecordAttachment::class)->orderBy('id');
    }
}
