<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreRefundRequest extends FormRequest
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
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999.99'],
            'method' => ['sometimes', 'string', Rule::in(['cash', 'card', 'bank', 'cheque'])],
            'reference' => ['nullable', 'string', 'max:120'],
            'notes' => ['required', 'string', 'min:3', 'max:1000'],
        ];
    }
}
