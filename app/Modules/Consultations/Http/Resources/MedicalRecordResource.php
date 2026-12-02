<?php

declare(strict_types=1);

namespace App\Modules\Consultations\Http\Resources;

use App\Modules\Consultations\Models\MedicalRecord;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin MedicalRecord
 */
class MedicalRecordResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $this->loadMissing(['patient', 'doctor.department', 'attachments']);

        return [
            'id' => $this->id,
            'record_number' => $this->record_number,
            'patient_id' => $this->patient_id,
            'patient' => [
                'id' => $this->patient->id,
                'patient_number' => $this->patient->patient_number,
                'name' => $this->patient->name,
            ],
            'doctor_id' => $this->doctor_id,
            'doctor' => [
                'id' => $this->doctor->id,
                'doctor_number' => $this->doctor->doctor_number,
                'name' => $this->doctor->name,
                'department' => $this->doctor->department?->name,
            ],
            'consultation_id' => $this->consultation_id,
            'category' => $this->category,
            'title' => $this->title,
            'description' => $this->description,
            'recorded_date' => $this->recorded_date?->format('Y-m-d'),
            'severity' => $this->severity,
            'metadata' => $this->metadata,
            'attachments' => MedicalRecordAttachmentResource::collection($this->attachments)->resolve($request),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
