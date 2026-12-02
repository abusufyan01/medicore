<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Http\Requests;

use App\Modules\Admissions\Models\Bed;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreBedRequest extends FormRequest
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
        $wardId = (int) $this->input('ward_id');

        return [
            'ward_id' => ['required', 'integer', 'exists:wards,id'],
            'bed_number' => [
                'required',
                'string',
                'max:30',
                Rule::unique('beds', 'bed_number')->where(fn ($q) => $q->where('ward_id', $wardId)->whereNull('deleted_at')),
            ],
            'status' => ['sometimes', 'string', Rule::in(Bed::STATUSES)],
            'notes' => ['nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
