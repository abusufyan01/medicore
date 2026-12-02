<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreAdmissionRequest extends FormRequest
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
            'patient_id' => ['required', 'integer', 'exists:patients,id'],
            'admitting_doctor_id' => ['required', 'integer', 'exists:doctors,id'],
            'department_id' => ['sometimes', 'nullable', 'integer', 'exists:departments,id'],
            'bed_id' => ['required', 'integer', 'exists:beds,id'],
            'admission_reason' => ['required', 'string', 'min:3', 'max:255'],
            'diagnosis_on_admission' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:4000'],
        ];
    }
}
