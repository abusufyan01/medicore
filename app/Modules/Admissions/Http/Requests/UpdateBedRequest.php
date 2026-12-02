<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Http\Requests;

use App\Modules\Admissions\Models\Bed;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateBedRequest extends FormRequest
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
        /** @var Bed|null $bed */
        $bed = $this->route('bed');
        $wardId = (int) ($this->input('ward_id') ?? $bed->ward_id ?? 0);

        return [
            'ward_id' => ['sometimes', 'integer', 'exists:wards,id'],
            'bed_number' => [
                'sometimes',
                'string',
                'max:30',
                Rule::unique('beds', 'bed_number')
                    ->where(fn ($q) => $q->where('ward_id', $wardId)->whereNull('deleted_at'))
                    ->ignore($bed?->id),
            ],
            'status' => ['sometimes', 'string', Rule::in(Bed::STATUSES)],
            'notes' => ['sometimes', 'nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
