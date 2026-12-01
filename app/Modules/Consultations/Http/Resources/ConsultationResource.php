<?php

declare(strict_types=1);

namespace App\Modules\Consultations\Http\Resources;

use App\Modules\Consultations\Models\Consultation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Consultation
 */
class ConsultationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $this->loadMissing(['patient', 'doctor.department', 'appointment', 'vital', 'consultationDiagnoses.diagnosis', 'addenda.author']);

        return [
            'id' => $this->id,
            'consultation_number' => $this->consultation_number,
            'appointment_id' => $this->appointment_id,
            'appointment_status' => $this->appointment->status,
            'patient_id' => $this->patient_id,
            'patient' => [
                'id' => $this->patient->id,
                'patient_number' => $this->patient->patient_number,
                'name' => $this->patient->name,
            ],
            'doctor_id' => $this->doctor_id,
            'doctor' => [
                'id' => $this->doctor->id,
                'name' => $this->doctor->full_name ?? $this->doctor->user?->name,
                'department' => $this->doctor->department?->name,
            ],
            'status' => $this->status,
            'symptoms' => $this->symptoms,
            'examination_notes' => $this->examination_notes,
            'treatment_plan' => $this->treatment_plan,
            'follow_up_date' => $this->follow_up_date?->format('Y-m-d'),
            'follow_up_instructions' => $this->follow_up_instructions,
            'vitals' => $this->vital !== null ? (new VitalResource($this->vital))->resolve($request) : null,
            'diagnoses' => $this->consultationDiagnoses->map(fn ($cd) => [
                'id' => $cd->id,
                'diagnosis_id' => $cd->diagnosis_id,
                'code' => $cd->diagnosis->code,
                'name' => $cd->diagnosis->name,
                'type' => $cd->type,
                'notes' => $cd->notes,
            ])->values()->all(),
            'addenda' => ConsultationAddendumResource::collection($this->addenda)->resolve($request),
            'started_at' => $this->started_at->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
