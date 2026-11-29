<?php

declare(strict_types=1);

namespace App\Modules\Appointments\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RescheduleAppointmentRequest extends FormRequest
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
            'doctor_id' => ['sometimes', 'nullable', 'integer', 'exists:doctors,id'],
            'appointment_date' => ['required', 'date_format:Y-m-d'],
            'start_time' => ['required', 'date_format:H:i'],
            'reason' => ['required', 'string', 'min:3', 'max:255'],
            'override_reason' => ['sometimes', 'nullable', 'string', 'min:3', 'max:255'],
        ];
    }
}
