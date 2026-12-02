<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class TransferBedRequest extends FormRequest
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
            'to_bed_id' => ['required', 'integer', 'exists:beds,id'],
            'reason' => ['required', 'string', 'min:3', 'max:255'],
        ];
    }
}
