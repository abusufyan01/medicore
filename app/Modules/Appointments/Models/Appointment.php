<?php

declare(strict_types=1);

namespace App\Modules\Appointments\Models;

use App\Modules\Auth\Models\User;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Doctors\Models\Department;
use App\Modules\Doctors\Models\Doctor;
use App\Modules\Patients\Models\Patient;
use App\Shared\Audit\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $appointment_number
 * @property int $patient_id
 * @property int $doctor_id
 * @property int|null $department_id
 * @property int|null $invoice_id
 * @property int $booked_by
 * @property int|null $rescheduled_from_id
 * @property Carbon $appointment_date
 * @property string $start_time
 * @property string $end_time
 * @property string $type
 * @property string $status
 * @property bool|null $is_active
 * @property string $consultation_fee_snapshot
 * @property Carbon|null $hold_expires_at
 * @property string|null $reason
 * @property string|null $notes
 * @property Carbon|null $confirmed_at
 * @property int|null $cancelled_by
 * @property string|null $cancelled_by_side
 * @property Carbon|null $cancelled_at
 * @property string|null $cancellation_reason
 * @property string|null $override_reason
 * @property string $refund_amount
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property Carbon|null $confirmed_at
 * @property Carbon|null $checked_in_at
 * @property int|null $checked_in_by
 * @property Carbon|null $cancelled_at
 * @property Carbon|null $no_show_at
 * @property \Illuminate\Support\Carbon|null $reminder_sent_at
 */
class Appointment extends Model
{
    use Auditable, SoftDeletes;

    public const STATUS_PENDING_PAYMENT = 'pending_payment';

    public const STATUS_CONFIRMED = 'confirmed';

    public const STATUS_CHECKED_IN = 'checked_in';

    public const STATUS_IN_PROGRESS = 'in_progress';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_NO_SHOW = 'no_show';

    public const STATUS_EXPIRED = 'expired';

    public const STATUS_SCHEDULED = 'scheduled';

    public const STATUS_IN_CONSULTATION = 'in_consultation';

    /** @var list<string> */
    public const ACTIVE_STATUSES = [
        self::STATUS_PENDING_PAYMENT,
        self::STATUS_CONFIRMED,
        self::STATUS_CHECKED_IN,
        self::STATUS_IN_PROGRESS,
        self::STATUS_IN_CONSULTATION,
    ];

    protected $fillable = [
        'appointment_number',
        'patient_id',
        'doctor_id',
        'department_id',
        'invoice_id',
        'booked_by',
        'appointment_date',
        'start_time',
        'end_time',
        'type',
        'status',
        'is_active',
        'consultation_fee_snapshot',
        'hold_expires_at',
        'reason',
        'notes',
        'confirmed_at',
        'cancelled_at',
        'cancellation_reason',
        'rescheduled_from_id',
        'cancelled_by',
        'cancelled_by_side',
        'override_reason',
        'refund_amount',
        'token_number',
        'reminder_sent_at',
        'checked_in_at',
        'checked_in_by',
        'no_show_at',
    ];

    protected function casts(): array
    {
        return [
            'patient_id' => 'integer',
            'doctor_id' => 'integer',
            'department_id' => 'integer',
            'invoice_id' => 'integer',
            'booked_by' => 'integer',
            'rescheduled_from_id' => 'integer',
            'cancelled_by' => 'integer',
            'checked_in_by' => 'integer',
            'token_number' => 'integer',
            'appointment_date' => 'date',
            'is_active' => 'boolean',
            'consultation_fee_snapshot' => 'decimal:2',
            'refund_amount' => 'decimal:2',
            'reminder_sent_at' => 'datetime',
            'hold_expires_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'checked_in_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'no_show_at' => 'datetime',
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
     * @return BelongsTo<Department, $this>
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * @return BelongsTo<Invoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function booker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'booked_by');
    }

    /**
     * @return BelongsTo<Appointment, $this>
     */
    public function rescheduledFrom(): BelongsTo
    {
        return $this->belongsTo(self::class, 'rescheduled_from_id');
    }
}
