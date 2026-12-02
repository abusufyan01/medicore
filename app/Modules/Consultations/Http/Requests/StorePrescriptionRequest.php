<?php

declare(strict_types=1);

namespace App\Modules\Consultations\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StorePrescriptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'consultation_id' => ['required', 'integer', 'exists:consultations,id'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'override_allergy_warning' => ['sometimes', 'boolean'],
            'allergy_override_reason' => ['nullable', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.medicine_id' => ['required', 'integer', 'exists:medicines,id'],
            'items.*.dosage' => ['required', 'string', 'max:80'],
            'items.*.frequency' => ['required', 'string', 'max:80'],
            'items.*.duration_days' => ['required', 'integer', 'min:1', 'max:365'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:1000'],
            'items.*.route' => ['nullable', 'string', 'max:40'],
            'items.*.instructions' => ['nullable', 'string', 'max:255'],
        ];
    }
}
