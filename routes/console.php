<?php

declare(strict_types=1);

use App\Modules\Appointments\Jobs\ExpirePendingAppointments;
use App\Modules\Appointments\Jobs\MarkNoShows;
use Illuminate\Support\Facades\Schedule;

Schedule::job(new ExpirePendingAppointments)
    ->everyMinute()
    ->withoutOverlapping();

Schedule::job(new MarkNoShows)
    ->everyFifteenMinutes()
    ->withoutOverlapping();
