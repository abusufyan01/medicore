<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Http\Requests;

use App\Modules\Admissions\Models\Admission;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DischargeAdmissionRequest extends FormRequest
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
            'discharge_diagnosis' => ['required', 'string', 'min:2', 'max:255'],
            'discharge_condition' => ['required', 'string', Rule::in(Admission::DISCHARGE_CONDITIONS)],
            'discharge_summary' => ['required', 'string', 'min:5', 'max:4000'],
            'discharge_instructions' => ['nullable', 'string', 'max:4000'],
            'discharged_at' => ['sometimes', 'nullable', 'date'],
            'override_clearance' => ['sometimes', 'boolean'],
            'clearance_override_reason' => ['nullable', 'string', 'min:3', 'max:255'],
        ];
    }
}
