<?php

declare(strict_types=1);

namespace App\Modules\Consultations\Http\Resources;

use App\Modules\Consultations\Models\ConsultationAddendum;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ConsultationAddendum
 */
class ConsultationAddendumResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $this->loadMissing('author');

        return [
            'id' => $this->id,
            'consultation_id' => $this->consultation_id,
            'authored_by' => $this->authored_by,
            'author_name' => $this->author->name,
            'content' => $this->content,
            'authored_at' => $this->authored_at->toIso8601String(),
        ];
    }
}
