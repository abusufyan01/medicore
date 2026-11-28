<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Requests;

use App\Modules\Billing\Models\Service;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateServiceRequest extends FormRequest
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
        /** @var Service $service */
        $service = $this->route('service');

        return [
            'code' => ['sometimes', 'required', 'string', 'min:2', 'max:30', Rule::unique('services', 'code')->ignore($service->id)],
            'name' => ['sometimes', 'required', 'string', 'min:2', 'max:150'],
            'category' => ['sometimes', 'required', 'string', Rule::in(['consultation', 'bed', 'laboratory', 'procedure', 'other'])],
            'price' => ['sometimes', 'required', 'numeric', 'min:0', 'max:999999999.99'],
            'tax_rate' => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'description' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
