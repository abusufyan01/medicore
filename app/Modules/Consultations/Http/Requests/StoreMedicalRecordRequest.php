<?php

declare(strict_types=1);

namespace App\Modules\Consultations\Http\Requests;

use App\Modules\Consultations\Models\MedicalRecord;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreMedicalRecordRequest extends FormRequest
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
            'patient_id' => ['required', 'integer', 'exists:patients,id'],
            'consultation_id' => ['nullable', 'integer', 'exists:consultations,id'],
            'category' => ['required', 'string', Rule::in(MedicalRecord::CATEGORIES)],
            'title' => ['required', 'string', 'min:2', 'max:200'],
            'description' => ['nullable', 'string', 'max:4000'],
            'recorded_date' => ['nullable', 'date_format:Y-m-d'],
            'severity' => ['nullable', 'string', 'max:30'],
            'metadata' => ['nullable', 'array'],
            'attachments' => ['sometimes', 'array', 'max:5'],
            'attachments.*' => ['file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:10240'],
        ];
    }
}
