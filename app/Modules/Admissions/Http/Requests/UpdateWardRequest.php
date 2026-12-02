<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Http\Requests;

use App\Modules\Admissions\Models\Ward;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateWardRequest extends FormRequest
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
        $wardId = $this->route('ward')->id ?? $this->route('ward');

        return [
            'code' => ['sometimes', 'string', 'max:30', Rule::unique('wards', 'code')->ignore($wardId)],
            'name' => ['sometimes', 'string', 'max:120', Rule::unique('wards', 'name')->ignore($wardId)],
            'type' => ['sometimes', 'string', Rule::in(Ward::TYPES)],
            'floor' => ['sometimes', 'nullable', 'string', 'max:40'],
            'daily_rate' => ['sometimes', 'numeric', 'min:0', 'max:999999.99'],
            'description' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
