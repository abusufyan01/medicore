<?php

declare(strict_types=1);

use App\Modules\Consultations\Http\Controllers\ConsultationController;
use App\Modules\Consultations\Http\Controllers\DiagnosisController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->group(function (): void {
    Route::get('/diagnoses', [DiagnosisController::class, 'index'])
        ->middleware('permission:consultations.view')
        ->name('v1.diagnoses.index');

    Route::prefix('consultations')->group(function (): void {
        Route::get('/', [ConsultationController::class, 'index'])
            ->middleware('permission:consultations.view')
            ->name('v1.consultations.index');

        Route::post('/', [ConsultationController::class, 'store'])
            ->middleware('permission:consultations.create')
            ->name('v1.consultations.store');

        Route::get('/{consultation}', [ConsultationController::class, 'show'])
            ->middleware('permission:consultations.view')
            ->name('v1.consultations.show');

        Route::patch('/{consultation}', [ConsultationController::class, 'update'])
            ->middleware('permission:consultations.update')
            ->name('v1.consultations.update');

        Route::post('/{consultation}/complete', [ConsultationController::class, 'complete'])
            ->middleware('permission:consultations.complete')
            ->name('v1.consultations.complete');

        Route::post('/{consultation}/addenda', [ConsultationController::class, 'storeAddendum'])
            ->middleware('permission:consultations.update')
            ->name('v1.consultations.addenda.store');
    });
});
