<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Http\Resources;

use App\Modules\Admissions\Models\Ward;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Ward
 */
class WardResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'type' => $this->type,
            'floor' => $this->floor,
            'daily_rate' => $this->daily_rate,
            'description' => $this->description,
            'is_active' => $this->is_active,
            'beds_count' => $this->whenCounted('beds'),
            'available_beds_count' => $this->when($this->available_beds_count !== null, (int) $this->available_beds_count),
            'beds' => BedResource::collection($this->whenLoaded('beds')),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
