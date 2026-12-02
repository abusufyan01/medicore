<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Http\Resources;

use App\Modules\Admissions\Models\Bed;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Bed
 */
class BedResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'ward_id' => $this->ward_id,
            'ward' => $this->whenLoaded('ward', fn () => [
                'id' => $this->ward->id,
                'code' => $this->ward->code,
                'name' => $this->ward->name,
                'type' => $this->ward->type,
                'daily_rate' => $this->ward->daily_rate,
            ]),
            'bed_number' => $this->bed_number,
            'status' => $this->status,
            'notes' => $this->notes,
            'is_active' => $this->is_active,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
