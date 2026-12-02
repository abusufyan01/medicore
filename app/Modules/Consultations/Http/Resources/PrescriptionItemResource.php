<?php

declare(strict_types=1);

namespace App\Modules\Consultations\Http\Resources;

use App\Modules\Consultations\Models\PrescriptionItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin PrescriptionItem
 */
class PrescriptionItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'medicine_id' => $this->medicine_id,
            'medicine_name_snapshot' => $this->medicine_name_snapshot,
            'dosage' => $this->dosage,
            'frequency' => $this->frequency,
            'duration_days' => $this->duration_days,
            'quantity' => $this->quantity,
            'route' => $this->route,
            'instructions' => $this->instructions,
        ];
    }
}
