<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Events;

use App\Modules\Admissions\Models\Admission;
use App\Modules\Admissions\Models\BedTransfer;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class PatientTransferred
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly Admission $admission,
        public readonly BedTransfer $transfer,
    ) {}
}
