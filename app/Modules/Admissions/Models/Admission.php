<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Models;

use App\Modules\Auth\Models\User;
use App\Modules\Billing\Models\Invoice;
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
 * @property string $admission_number
 * @property int $patient_id
 * @property int $admitting_doctor_id
 * @property int $department_id
 * @property int $ward_id
 * @property int $bed_id
 * @property int $admitted_by
 * @property string $status
 * @property int|null $active_bed_key
 * @property int|null $active_patient_key
 * @property Carbon $admitted_at
 * @property Carbon|null $discharged_at
 * @property string $admission_reason
 * @property string|null $diagnosis_on_admission
 * @property string|null $discharge_summary
 * @property string|null $notes
 */
class Admission extends Model
{
    use Auditable;

    public const STATUS_ADMITTED = 'admitted';

    public const STATUS_DISCHARGED = 'discharged';

    public const STATUS_CANCELLED = 'cancelled';

    public const CONDITION_IMPROVED = 'improved';

    public const CONDITION_RECOVERED = 'recovered';

    public const CONDITION_STABLE = 'stable';

    public const CONDITION_REFERRED = 'referred';

    public const CONDITION_LAMA = 'lama';

    public const CONDITION_DECEASED = 'deceased';

    /** @var list<string> */
    public const DISCHARGE_CONDITIONS = [
        self::CONDITION_IMPROVED,
        self::CONDITION_RECOVERED,
        self::CONDITION_STABLE,
        self::CONDITION_REFERRED,
        self::CONDITION_LAMA,
        self::CONDITION_DECEASED,
    ];

    protected $fillable = [
        'admission_number',
        'patient_id',
        'admitting_doctor_id',
        'department_id',
        'ward_id',
        'bed_id',
        'admitted_by',
        'status',
        'active_bed_key',
        'active_patient_key',
        'admitted_at',
        'discharged_at',
        'discharge_diagnosis', 'discharge_condition', 'discharge_instructions', 'discharged_by', 'clearance_override_reason',
        'admission_reason',
        'diagnosis_on_admission',
        'discharge_summary',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'patient_id' => 'integer',
            'admitting_doctor_id' => 'integer',
            'department_id' => 'integer',
            'ward_id' => 'integer',
            'bed_id' => 'integer',
            'admitted_by' => 'integer',
            'active_bed_key' => 'integer',
            'active_patient_key' => 'integer',
            'discharged_by' => 'integer',
            'admitted_at' => 'datetime',
            'discharged_at' => 'datetime',
        ];
    }

    public function isAdmitted(): bool
    {
        return $this->status === self::STATUS_ADMITTED;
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
    public function admittingDoctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class, 'admitting_doctor_id');
    }

    /**
     * @return HasOne<Invoice, $this>
     */
    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class, 'admission_id')->latestOfMany();
    }

    /**
     * @return BelongsTo<Department, $this>
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * @return BelongsTo<Ward, $this>
     */
    public function ward(): BelongsTo
    {
        return $this->belongsTo(Ward::class);
    }

    /**
     * @return BelongsTo<Bed, $this>
     */
    public function bed(): BelongsTo
    {
        return $this->belongsTo(Bed::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function admitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admitted_by');
    }

    /**
     * @return HasMany<BedTransfer, $this>
     */
    public function transfers(): HasMany
    {
        return $this->hasMany(BedTransfer::class)->orderBy('id');
    }
}
