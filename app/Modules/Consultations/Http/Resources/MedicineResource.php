<?php

declare(strict_types=1);

namespace App\Modules\Consultations\Http\Resources;

use App\Modules\Consultations\Models\Medicine;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Medicine
 */
class MedicineResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'generic_name' => $this->generic_name,
            'drug_class' => $this->drug_class,
            'dosage_form' => $this->dosage_form,
            'strength' => $this->strength,
            'default_route' => $this->default_route,
            'default_instructions' => $this->default_instructions,
            'is_active' => $this->is_active,
        ];
    }
}
