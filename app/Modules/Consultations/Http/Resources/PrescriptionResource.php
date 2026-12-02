<?php

declare(strict_types=1);

namespace App\Modules\Consultations\Http\Resources;

use App\Modules\Consultations\Models\Prescription;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Prescription
 */
class PrescriptionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $this->loadMissing(['patient', 'doctor.user', 'doctor.department', 'items']);

        return [
            'id' => $this->id,
            'prescription_number' => $this->prescription_number,
            'consultation_id' => $this->consultation_id,
            'patient_id' => $this->patient_id,
            'patient' => [
                'id' => $this->patient->id,
                'patient_number' => $this->patient->patient_number,
                'name' => $this->patient->name,
            ],
            'doctor_id' => $this->doctor_id,
            'doctor' => [
                'id' => $this->doctor->id,
                'license_number' => $this->doctor->license_number,
                'name' => $this->doctor->user?->name,
                'department' => $this->doctor->department?->name,
            ],
            'status' => $this->status,
            'notes' => $this->notes,
            'allergy_warnings' => $this->allergy_warnings,
            'allergy_override_reason' => $this->allergy_override_reason,
            'items' => PrescriptionItemResource::collection($this->items)->resolve($request),
            'issued_at' => $this->issued_at->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'cancellation_reason' => $this->cancellation_reason,
        ];
    }
}
