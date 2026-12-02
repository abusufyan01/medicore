<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Http\Resources;

use App\Modules\Admissions\Models\Admission;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Admission
 */
class AdmissionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $this->loadMissing(['patient', 'admittingDoctor.department', 'department', 'ward', 'bed', 'transfers']);

        return [
            'id' => $this->id,
            'admission_number' => $this->admission_number,
            'status' => $this->status,
            'patient' => [
                'id' => $this->patient->id,
                'patient_number' => $this->patient->patient_number,
                'name' => $this->patient->name,
            ],
            'admitting_doctor' => [
                'id' => $this->admittingDoctor->id,
                'doctor_number' => $this->admittingDoctor->doctor_number,
                'name' => $this->admittingDoctor->name,
                'department' => $this->admittingDoctor->department?->name,
            ],
            'department' => [
                'id' => $this->department->id,
                'name' => $this->department->name,
            ],
            'ward' => [
                'id' => $this->ward->id,
                'code' => $this->ward->code,
                'name' => $this->ward->name,
                'type' => $this->ward->type,
                'daily_rate' => $this->ward->daily_rate,
            ],
            'bed' => [
                'id' => $this->bed->id,
                'bed_number' => $this->bed->bed_number,
                'status' => $this->bed->status,
            ],
            'admission_reason' => $this->admission_reason,
            'diagnosis_on_admission' => $this->diagnosis_on_admission,
            'discharge_summary' => $this->discharge_summary,
            'notes' => $this->notes,
            'admitted_at' => $this->admitted_at->toIso8601String(),
            'discharged_at' => $this->discharged_at?->toIso8601String(),
            'transfers' => BedTransferResource::collection($this->transfers)->resolve($request),
        ];
    }
}
