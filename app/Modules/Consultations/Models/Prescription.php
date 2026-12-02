<?php

declare(strict_types=1);

namespace App\Modules\Consultations\Models;

use App\Modules\Auth\Models\User;
use App\Modules\Doctors\Models\Doctor;
use App\Modules\Patients\Models\Patient;
use App\Shared\Audit\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $prescription_number
 * @property int $consultation_id
 * @property int $patient_id
 * @property int $doctor_id
 * @property string $status
 * @property string|null $notes
 * @property array<int, array<string, mixed>>|null $allergy_warnings
 * @property string|null $allergy_override_reason
 * @property Carbon $issued_at
 * @property Carbon|null $cancelled_at
 * @property int|null $cancelled_by
 * @property string|null $cancellation_reason
 */
class Prescription extends Model
{
    use Auditable;

    public const STATUS_ISSUED = 'issued';

    public const STATUS_DISPENSED = 'dispensed';

    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'prescription_number',
        'consultation_id',
        'patient_id',
        'doctor_id',
        'status',
        'notes',
        'allergy_warnings',
        'allergy_override_reason',
        'issued_at',
        'cancelled_at',
        'cancelled_by',
        'cancellation_reason',
    ];

    protected function casts(): array
    {
        return [
            'consultation_id' => 'integer',
            'patient_id' => 'integer',
            'doctor_id' => 'integer',
            'cancelled_by' => 'integer',
            'allergy_warnings' => 'array',
            'issued_at' => 'datetime',
            'cancelled_at' => 'datetime',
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
     * @return BelongsTo<User, $this>
     */
    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    /**
     * @return HasMany<PrescriptionItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(PrescriptionItem::class)->orderBy('id');
    }
}
