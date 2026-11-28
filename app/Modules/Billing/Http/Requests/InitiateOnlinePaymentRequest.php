<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class InitiateOnlinePaymentRequest extends FormRequest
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
            'invoice_id' => ['required', 'integer', 'exists:invoices,id'],
            'amount' => ['sometimes', 'nullable', 'numeric', 'gt:0', 'max:999999999.99'],
            'gateway' => ['sometimes', 'nullable', 'string', 'max:40'],
            'return_url' => ['sometimes', 'nullable', 'url', 'max:300'],
        ];
    }
}
