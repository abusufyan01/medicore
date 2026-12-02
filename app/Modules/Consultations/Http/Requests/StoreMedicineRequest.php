<?php

declare(strict_types=1);

namespace App\Modules\Consultations\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreMedicineRequest extends FormRequest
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
            'code' => ['required', 'string', 'max:40', 'unique:medicines,code'],
            'name' => ['required', 'string', 'max:160'],
            'generic_name' => ['required', 'string', 'max:160'],
            'drug_class' => ['nullable', 'string', 'max:100'],
            'dosage_form' => ['required', 'string', Rule::in(['tablet', 'capsule', 'syrup', 'injection', 'inhaler', 'drops', 'cream', 'ointment'])],
            'strength' => ['required', 'string', 'max:60'],
            'default_route' => ['sometimes', 'string', Rule::in(['oral', 'iv', 'im', 'sc', 'topical', 'inhalation', 'ophthalmic', 'otic'])],
            'default_instructions' => ['nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
