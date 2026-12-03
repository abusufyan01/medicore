<?php

declare(strict_types=1);

use App\Modules\Notifications\Http\Controllers\FailedJobController;
use App\Modules\Notifications\Http\Controllers\NotificationController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'permission:notifications.view'])
    ->prefix('notifications')
    ->group(function (): void {
        Route::get('/', [NotificationController::class, 'index'])
            ->name('v1.notifications.index');

        Route::post('/read-all', [NotificationController::class, 'markAllRead'])
            ->name('v1.notifications.read-all');

        Route::post('/{notification}/read', [NotificationController::class, 'markRead'])
            ->name('v1.notifications.read');
    });

Route::middleware(['auth:sanctum', 'permission:notifications.manage'])
    ->prefix('admin/failed-jobs')
    ->group(function (): void {
        Route::get('/', [FailedJobController::class, 'index'])
            ->name('v1.admin.failed-jobs.index');

        Route::post('/{uuid}/retry', [FailedJobController::class, 'retry'])
            ->name('v1.admin.failed-jobs.retry');
    });
