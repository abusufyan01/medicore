<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Http\Requests;

use App\Modules\Admissions\Models\Ward;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreWardRequest extends FormRequest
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
            'code' => ['required', 'string', 'max:30', 'unique:wards,code'],
            'name' => ['required', 'string', 'max:120', 'unique:wards,name'],
            'type' => ['required', 'string', Rule::in(Ward::TYPES)],
            'floor' => ['nullable', 'string', 'max:40'],
            'daily_rate' => ['required', 'numeric', 'min:0', 'max:999999.99'],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
