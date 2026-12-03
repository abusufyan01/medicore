<?php

declare(strict_types=1);

use App\Modules\Notifications\Http\Controllers\FailedJobController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'permission:notifications.manage'])
    ->prefix('admin/failed-jobs')
    ->group(function (): void {
        Route::get('/', [FailedJobController::class, 'index'])
            ->name('v1.admin.failed-jobs.index');

        Route::post('/{uuid}/retry', [FailedJobController::class, 'retry'])
            ->name('v1.admin.failed-jobs.retry');
    });
