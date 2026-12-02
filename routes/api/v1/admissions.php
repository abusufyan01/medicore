<?php

declare(strict_types=1);

use App\Modules\Admissions\Http\Controllers\BedController;
use App\Modules\Admissions\Http\Controllers\WardController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->group(function (): void {
    Route::prefix('wards')->group(function (): void {
        Route::get('/', [WardController::class, 'index'])
            ->middleware('permission:wards.view')
            ->name('v1.wards.index');

        Route::post('/', [WardController::class, 'store'])
            ->middleware('permission:wards.manage')
            ->name('v1.wards.store');

        Route::get('/{ward}', [WardController::class, 'show'])
            ->middleware('permission:wards.view')
            ->name('v1.wards.show');

        Route::patch('/{ward}', [WardController::class, 'update'])
            ->middleware('permission:wards.manage')
            ->name('v1.wards.update');

        Route::delete('/{ward}', [WardController::class, 'destroy'])
            ->middleware('permission:wards.manage')
            ->name('v1.wards.destroy');
    });

    Route::prefix('beds')->group(function (): void {
        Route::get('/availability', [BedController::class, 'availability'])
            ->middleware('permission:beds.view')
            ->name('v1.beds.availability');

        Route::get('/', [BedController::class, 'index'])
            ->middleware('permission:beds.view')
            ->name('v1.beds.index');

        Route::post('/', [BedController::class, 'store'])
            ->middleware('permission:beds.manage')
            ->name('v1.beds.store');

        Route::get('/{bed}', [BedController::class, 'show'])
            ->middleware('permission:beds.view')
            ->name('v1.beds.show');

        Route::patch('/{bed}', [BedController::class, 'update'])
            ->middleware('permission:beds.manage')
            ->name('v1.beds.update');

        Route::delete('/{bed}', [BedController::class, 'destroy'])
            ->middleware('permission:beds.manage')
            ->name('v1.beds.destroy');
    });
});
