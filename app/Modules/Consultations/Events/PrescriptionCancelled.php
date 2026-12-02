<?php

declare(strict_types=1);

namespace App\Modules\Consultations\Events;

use App\Modules\Consultations\Models\Prescription;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class PrescriptionCancelled
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly Prescription $prescription,
    ) {}
}
