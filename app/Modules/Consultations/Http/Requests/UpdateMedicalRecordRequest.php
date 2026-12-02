<?php

declare(strict_types=1);

namespace App\Modules\Consultations\Http\Requests;

use App\Modules\Consultations\Models\MedicalRecord;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateMedicalRecordRequest extends FormRequest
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
            'category' => ['sometimes', 'string', Rule::in(MedicalRecord::CATEGORIES)],
            'title' => ['sometimes', 'string', 'min:2', 'max:200'],
            'description' => ['sometimes', 'nullable', 'string', 'max:4000'],
            'recorded_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'severity' => ['sometimes', 'nullable', 'string', 'max:30'],
            'metadata' => ['sometimes', 'nullable', 'array'],
        ];
    }
}
