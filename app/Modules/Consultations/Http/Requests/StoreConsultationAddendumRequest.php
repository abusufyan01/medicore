<?php

declare(strict_types=1);

namespace App\Modules\Consultations\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreConsultationAddendumRequest extends FormRequest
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
            'content' => ['required', 'string', 'min:3', 'max:4000'],
        ];
    }
}
