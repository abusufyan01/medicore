<?php

declare(strict_types=1);

use App\Modules\Appointments\Http\Controllers\AppointmentController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->group(function (): void {
    Route::prefix('appointments')->group(function (): void {
        Route::get('/', [AppointmentController::class, 'index'])
            ->middleware('permission:appointments.view')
            ->name('v1.appointments.index');

        Route::post('/', [AppointmentController::class, 'store'])
            ->middleware('permission:appointments.create')
            ->name('v1.appointments.store');

        Route::get('/{appointment}', [AppointmentController::class, 'show'])
            ->middleware('permission:appointments.view')
            ->name('v1.appointments.show');

        Route::post('/{appointment}/cancel', [AppointmentController::class, 'cancel'])
            ->middleware('permission:appointments.view')
            ->name('v1.appointments.cancel');

        Route::post('/{appointment}/reschedule', [AppointmentController::class, 'reschedule'])
            ->middleware('permission:appointments.view')
            ->name('v1.appointments.reschedule');

        Route::post('/{appointment}/check-in', [AppointmentController::class, 'checkIn'])
            ->middleware('permission:appointments.manage')
            ->name('v1.appointments.check-in');

        Route::post('/{appointment}/no-show', [AppointmentController::class, 'noShow'])
            ->middleware('permission:appointments.manage')
            ->name('v1.appointments.no-show');
    });

});
