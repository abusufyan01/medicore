<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreServiceRequest extends FormRequest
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
            'code' => ['required', 'string', 'min:2', 'max:30', 'unique:services,code'],
            'name' => ['required', 'string', 'min:2', 'max:150'],
            'category' => ['required', 'string', Rule::in(['consultation', 'bed', 'laboratory', 'procedure', 'other'])],
            'price' => ['required', 'numeric', 'min:0', 'max:999999999.99'],
            'tax_rate' => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
