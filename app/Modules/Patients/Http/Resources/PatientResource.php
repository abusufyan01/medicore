<?php

declare(strict_types=1);

namespace App\Modules\Patients\Http\Resources;

use App\Modules\Patients\Models\Patient;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Patient
 */
class PatientResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $actor = $request->user();
        $hideClinicalFields = $actor !== null
            && ($actor->hasRole('receptionist') || $actor->hasRole('accountant'))
            && ! $actor->hasRole('admin')
            && ! $actor->hasRole('doctor')
            && ! $actor->hasRole('nurse');

        return [
            'id' => $this->id,
            'patient_number' => $this->patient_number,
            'user_id' => $this->user_id,
            'name' => $this->name,
            'phone' => $this->phone,
            'email' => $this->email,
            'date_of_birth' => $this->date_of_birth->format('Y-m-d'),
            'gender' => $this->gender,
            'address' => $this->address,
            'guardian_name' => $this->guardian_name,
            'guardian_phone' => $this->guardian_phone,
            'is_active' => $this->is_active,
            'national_id' => $this->when(! $hideClinicalFields, $this->national_id),
            'blood_group' => $this->when(! $hideClinicalFields, $this->blood_group),
            'emergency_contact_name' => $this->when(! $hideClinicalFields, $this->emergency_contact_name),
            'emergency_contact_phone' => $this->when(! $hideClinicalFields, $this->emergency_contact_phone),
            'allergies' => $this->when(! $hideClinicalFields, $this->allergies),
            'chronic_conditions' => $this->when(! $hideClinicalFields, $this->chronic_conditions),
            'notes' => $this->when(! $hideClinicalFields, $this->notes),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
