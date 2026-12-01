<?php

declare(strict_types=1);

namespace App\Modules\Consultations\Models;

use App\Modules\Auth\Models\User;
use App\Shared\Audit\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $consultation_id
 * @property int $authored_by
 * @property string $content
 * @property \Illuminate\Support\Carbon $authored_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */

class ConsultationAddendum extends Model
{
    use Auditable;

    protected $table = 'consultation_addenda';

    protected $fillable = [
        'consultation_id',
        'authored_by',
        'content',
        'authored_at',
    ];

    protected function casts(): array
    {
        return [
            'consultation_id' => 'integer',
            'authored_by' => 'integer',
            'authored_at' => 'datetime',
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
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'authored_by');
    }
}
