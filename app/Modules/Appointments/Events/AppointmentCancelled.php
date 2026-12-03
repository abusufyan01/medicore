<?php

declare(strict_types=1);

namespace App\Modules\Appointments\Events;

use App\Modules\Appointments\Models\Appointment;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class AppointmentCancelled implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly Appointment $appointment,
    ) {}
}
