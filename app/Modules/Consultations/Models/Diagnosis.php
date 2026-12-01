<?php

declare(strict_types=1);

namespace App\Modules\Consultations\Models;

use App\Shared\Audit\Auditable;
use Illuminate\Database\Eloquent\Model;

class Diagnosis extends Model
{
    use Auditable;

    protected $fillable = [
        'code',
        'name',
        'category',
        'description',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }
}
