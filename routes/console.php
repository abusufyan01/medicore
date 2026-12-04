<?php

declare(strict_types=1);

use App\Modules\Appointments\Jobs\ExpirePendingAppointments;
use App\Modules\Appointments\Jobs\MarkNoShows;
use App\Modules\Notifications\Jobs\SendAppointmentRemindersJob;
use Illuminate\Support\Facades\Schedule;

Schedule::job(new ExpirePendingAppointments)
    ->everyMinute()
    ->withoutOverlapping();

Schedule::job(new MarkNoShows)
    ->everyFifteenMinutes()
    ->withoutOverlapping();

Schedule::job(new SendAppointmentRemindersJob)
    ->hourly()
    ->withoutOverlapping();

Schedule::command('backup:run')
    ->dailyAt('02:00')
    ->withoutOverlapping();

Schedule::command('sanctum:prune-expired --hours=24')
    ->dailyAt('03:00');
