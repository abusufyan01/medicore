<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Http\Resources;

use App\Modules\Admissions\Models\BedTransfer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin BedTransfer
 */
class BedTransferResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $this->loadMissing(['fromWard', 'fromBed', 'toWard', 'toBed']);

        return [
            'id' => $this->id,
            'from_ward' => [
                'id' => $this->fromWard->id,
                'code' => $this->fromWard->code,
                'name' => $this->fromWard->name,
            ],
            'from_bed' => [
                'id' => $this->fromBed->id,
                'bed_number' => $this->fromBed->bed_number,
            ],
            'to_ward' => [
                'id' => $this->toWard->id,
                'code' => $this->toWard->code,
                'name' => $this->toWard->name,
            ],
            'to_bed' => [
                'id' => $this->toBed->id,
                'bed_number' => $this->toBed->bed_number,
            ],
            'reason' => $this->reason,
            'transferred_at' => $this->transferred_at->toIso8601String(),
        ];
    }
}
