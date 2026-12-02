<?php

declare(strict_types=1);

namespace App\Modules\Consultations\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreMedicalRecordAttachmentRequest extends FormRequest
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
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:10240'],
        ];
    }
}
