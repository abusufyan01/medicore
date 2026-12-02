<?php

declare(strict_types=1);

namespace App\Modules\Consultations\Models;

use App\Modules\Appointments\Models\Appointment;
use App\Modules\Doctors\Models\Department;
use App\Modules\Doctors\Models\Doctor;
use App\Modules\Patients\Models\Patient;
use App\Shared\Audit\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $consultation_number
 * @property int $appointment_id
 * @property int $patient_id
 * @property int $doctor_id
 * @property int|null $department_id
 * @property string $status
 * @property string|null $symptoms
 * @property string|null $examination_notes
 * @property string|null $treatment_plan
 * @property Carbon|null $follow_up_date
 * @property string|null $follow_up_instructions
 * @property Carbon $started_at
 * @property Carbon|null $completed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Consultation extends Model
{
    use Auditable;

    public const STATUS_IN_PROGRESS = 'in_progress';

    public const STATUS_COMPLETED = 'completed';

    protected $fillable = [
        'consultation_number',
        'appointment_id',
        'patient_id',
        'doctor_id',
        'department_id',
        'status',
        'symptoms',
        'examination_notes',
        'treatment_plan',
        'follow_up_date',
        'follow_up_instructions',
        'started_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'appointment_id' => 'integer',
            'patient_id' => 'integer',
            'doctor_id' => 'integer',
            'department_id' => 'integer',
            'follow_up_date' => 'date',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function isCompleted(): bool
    {
        return $this->status === self::STATUS_COMPLETED;
    }

    /**
     * @return BelongsTo<Appointment, $this>
     */
    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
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
     * @return BelongsTo<Department, $this>
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * @return HasOne<Vital, $this>
     */
    public function vital(): HasOne
    {
        return $this->hasOne(Vital::class);
    }

    /**
     * @return HasMany<ConsultationDiagnosis, $this>
     */
    public function consultationDiagnoses(): HasMany
    {
        return $this->hasMany(ConsultationDiagnosis::class)->orderBy('id');
    }

    /**
     * @return HasMany<ConsultationAddendum, $this>
     */
    public function addenda(): HasMany
    {
        return $this->hasMany(ConsultationAddendum::class)->orderBy('authored_at')->orderBy('id');
    }

    /**
     * @return HasMany<Prescription, $this>
     */
    public function prescriptions(): HasMany
    {
        return $this->hasMany(Prescription::class)->orderBy('id');
    }
}
