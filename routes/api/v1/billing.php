<?php

declare(strict_types=1);

use App\Modules\Billing\Http\Controllers\ServiceController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->group(function (): void {
    Route::prefix('services')->group(function (): void {
        Route::get('/', [ServiceController::class, 'index'])
            ->middleware('permission:services.view')
            ->name('v1.services.index');

        Route::post('/', [ServiceController::class, 'store'])
            ->middleware('permission:services.manage')
            ->name('v1.services.store');

        Route::get('/{service}', [ServiceController::class, 'show'])
            ->middleware('permission:services.view')
            ->name('v1.services.show');

        Route::patch('/{service}', [ServiceController::class, 'update'])
            ->middleware('permission:services.manage')
            ->name('v1.services.update');

        Route::delete('/{service}', [ServiceController::class, 'destroy'])
            ->middleware('permission:services.manage')
            ->name('v1.services.destroy');
    });
});
