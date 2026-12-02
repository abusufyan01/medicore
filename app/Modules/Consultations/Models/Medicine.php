<?php

declare(strict_types=1);

namespace App\Modules\Consultations\Models;

use App\Shared\Audit\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string $generic_name
 * @property string|null $drug_class
 * @property string $dosage_form
 * @property string $strength
 * @property string $default_route
 * @property string|null $default_instructions
 * @property bool $is_active
 */
class Medicine extends Model
{
    use Auditable, SoftDeletes;

    protected $fillable = [
        'code',
        'name',
        'generic_name',
        'drug_class',
        'dosage_form',
        'strength',
        'default_route',
        'default_instructions',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }
}
