<?php

declare(strict_types=1);

namespace App\Modules\Doctors\Http\Resources;

use App\Modules\Doctors\Models\DoctorLeave;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin DoctorLeave
 */
class DoctorLeaveResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'doctor_id' => $this->doctor_id,
            'start_date' => $this->start_date->format('Y-m-d'),
            'end_date' => $this->end_date->format('Y-m-d'),
            'start_time' => $this->start_time !== null ? substr($this->start_time, 0, 5) : null,
            'end_time' => $this->end_time !== null ? substr($this->end_time, 0, 5) : null,
            'reason' => $this->reason,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
