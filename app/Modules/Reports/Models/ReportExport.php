<?php

declare(strict_types=1);

namespace App\Modules\Reports\Models;

use App\Modules\Auth\Models\User;
use App\Shared\Audit\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $export_number
 * @property int $user_id
 * @property string $report_type
 * @property array<string, mixed> $filters
 * @property string $status
 * @property string $disk
 * @property string|null $file_path
 * @property int $row_count
 * @property Carbon|null $completed_at
 * @property Carbon|null $expires_at
 * @property string|null $error_message
 */
class ReportExport extends Model
{
    use Auditable;

    public const STATUS_QUEUED = 'queued';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_READY = 'ready';

    public const STATUS_FAILED = 'failed';

    public const TYPE_OPERATIONAL = 'operational';

    public const TYPE_CLINICAL = 'clinical';

    public const TYPE_FINANCIAL = 'financial';

    protected $fillable = [
        'export_number',
        'user_id',
        'report_type',
        'filters',
        'status',
        'disk',
        'file_path',
        'row_count',
        'completed_at',
        'expires_at',
        'error_message',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'filters' => 'array',
            'row_count' => 'integer',
            'completed_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
