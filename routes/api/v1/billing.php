<?php

declare(strict_types=1);

use App\Modules\Billing\Http\Controllers\InvoiceController;
use App\Modules\Billing\Http\Controllers\OnlinePaymentController;
use App\Modules\Billing\Http\Controllers\PaymentController;
use App\Modules\Billing\Http\Controllers\PaymentWebhookController;
use App\Modules\Billing\Http\Controllers\RefundController;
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

    Route::prefix('invoices')->group(function (): void {
        Route::get('/', [InvoiceController::class, 'index'])
            ->middleware('permission:invoices.view')
            ->name('v1.invoices.index');

        Route::post('/', [InvoiceController::class, 'store'])
            ->middleware('permission:invoices.create')
            ->name('v1.invoices.store');

        Route::get('/{invoice}', [InvoiceController::class, 'show'])
            ->middleware('permission:invoices.view')
            ->name('v1.invoices.show');

        Route::patch('/{invoice}', [InvoiceController::class, 'update'])
            ->middleware('permission:invoices.update')
            ->name('v1.invoices.update');

        Route::post('/{invoice}/issue', [InvoiceController::class, 'issue'])
            ->middleware('permission:invoices.issue')
            ->name('v1.invoices.issue');

        Route::post('/{invoice}/cancel', [InvoiceController::class, 'cancel'])
            ->middleware('permission:invoices.cancel')
            ->name('v1.invoices.cancel');

        Route::get('/{invoice}/payments', [PaymentController::class, 'index'])
            ->middleware('permission:invoices.view')
            ->name('v1.invoices.payments.index');

        Route::post('/{invoice}/payments', [PaymentController::class, 'store'])
            ->middleware('permission:payments.create')
            ->name('v1.invoices.payments.store');
    });

    Route::prefix('payments')->group(function (): void {
        Route::post('/{payment}/refund', [RefundController::class, 'store'])
            ->middleware('permission:payments.refund')
            ->name('v1.payments.refund');

        Route::post('/{payment}/approve-refund', [RefundController::class, 'approve'])
            ->middleware('permission:payments.approve_refund')
            ->name('v1.payments.approve-refund');

        Route::post('/online/initiate', [OnlinePaymentController::class, 'initiate'])
            ->middleware('permission:invoices.view')
            ->name('v1.payments.online.initiate');
    });

});

// Public webhook endpoint (verified via HMAC signature, outside auth:sanctum)
Route::post('/webhooks/payments/{gateway}', [PaymentWebhookController::class, 'handle'])
    ->name('v1.webhooks.payments.handle');
