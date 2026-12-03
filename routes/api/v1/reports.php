<?php

declare(strict_types=1);

use App\Modules\Reports\Http\Controllers\DashboardController;
use App\Modules\Reports\Http\Controllers\ReportController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->group(function (): void {
    Route::get('/dashboard', [DashboardController::class, 'index'])
        ->middleware('permission:dashboard.view')
        ->name('v1.dashboard.index');

    Route::prefix('reports')->group(function (): void {
        Route::get('/operational', [ReportController::class, 'operational'])
            ->middleware('permission:reports.operational.view')
            ->name('v1.reports.operational');

        Route::get('/clinical', [ReportController::class, 'clinical'])
            ->middleware('permission:reports.clinical.view')
            ->name('v1.reports.clinical');

        Route::get('/financial', [ReportController::class, 'financial'])
            ->middleware('permission:reports.financial.view')
            ->name('v1.reports.financial');
    });
});