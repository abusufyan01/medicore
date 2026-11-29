<?php

declare(strict_types=1);

namespace App\Modules\Appointments\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CancelAppointmentRequest extends FormRequest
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
            'reason' => ['required', 'string', 'min:3', 'max:255'],
            'cancelled_by_side' => ['sometimes', 'nullable', Rule::in(['patient', 'hospital'])],
            'override_reason' => ['sometimes', 'nullable', 'string', 'min:3', 'max:255'],
        ];
    }
}
