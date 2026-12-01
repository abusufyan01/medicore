<?php

declare(strict_types=1);

namespace App\Modules\Consultations\Http\Resources;

use App\Modules\Consultations\Models\Vital;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Vital
 */
class VitalResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'systolic_bp' => $this->systolic_bp,
            'diastolic_bp' => $this->diastolic_bp,
            'pulse_bpm' => $this->pulse_bpm,
            'temperature_c' => $this->temperature_c,
            'respiratory_rate' => $this->respiratory_rate,
            'spo2_percent' => $this->spo2_percent,
            'weight_kg' => $this->weight_kg,
            'height_cm' => $this->height_cm,
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
