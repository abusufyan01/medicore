<?php

declare(strict_types=1);

namespace App\Modules\Consultations\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StartConsultationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'appointment_id' => ['required', 'integer', 'exists:appointments,id'],
            'symptoms' => ['nullable', 'string', 'max:4000'],
            'examination_notes' => ['nullable', 'string', 'max:4000'],
            'treatment_plan' => ['nullable', 'string', 'max:4000'],
            'follow_up_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'follow_up_instructions' => ['nullable', 'string', 'max:2000'],
            'vitals' => ['sometimes', 'array'],
            'vitals.systolic_bp' => ['nullable', 'integer', 'min:40', 'max:300'],
            'vitals.diastolic_bp' => ['nullable', 'integer', 'min:20', 'max:200'],
            'vitals.pulse_bpm' => ['nullable', 'integer', 'min:20', 'max:260'],
            'vitals.temperature_c' => ['nullable', 'numeric', 'min:30.0', 'max:45.0'],
            'vitals.respiratory_rate' => ['nullable', 'integer', 'min:5', 'max:80'],
            'vitals.spo2_percent' => ['nullable', 'integer', 'min:40', 'max:100'],
            'vitals.weight_kg' => ['nullable', 'numeric', 'min:0.5', 'max:500'],
            'vitals.height_cm' => ['nullable', 'numeric', 'min:20', 'max:280'],
            'diagnoses' => ['sometimes', 'array'],
            'diagnoses.*.diagnosis_id' => ['required', 'integer', 'distinct', 'exists:diagnoses,id'],
            'diagnoses.*.type' => ['sometimes', 'string', Rule::in(['primary', 'secondary', 'differential'])],
            'diagnoses.*.notes' => ['nullable', 'string', 'max:500'],
        ];
    }
}
