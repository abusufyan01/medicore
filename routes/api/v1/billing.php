<?php

declare(strict_types=1);

use App\Modules\Billing\Http\Controllers\BillingDashboardController;
use App\Modules\Billing\Http\Controllers\BillingDocumentController;
use App\Modules\Billing\Http\Controllers\ExpenseController;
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

    Route::get('/expense-categories', [ExpenseController::class, 'categories'])
        ->middleware('permission:expenses.view')
        ->name('v1.expense-categories.index');

    Route::prefix('expenses')->group(function (): void {
        Route::get('/', [ExpenseController::class, 'index'])
            ->middleware('permission:expenses.view')
            ->name('v1.expenses.index');

        Route::post('/', [ExpenseController::class, 'store'])
            ->middleware('permission:expenses.manage')
            ->name('v1.expenses.store');

        Route::get('/{expense}', [ExpenseController::class, 'show'])
            ->middleware('permission:expenses.view')
            ->name('v1.expenses.show');

        Route::patch('/{expense}', [ExpenseController::class, 'update'])
            ->middleware('permission:expenses.manage')
            ->name('v1.expenses.update');

        Route::post('/{expense}/void', [ExpenseController::class, 'void'])
            ->middleware('permission:expenses.manage')
            ->name('v1.expenses.void');

        Route::get('/{expense}/attachment', [ExpenseController::class, 'downloadAttachment'])
            ->middleware('permission:expenses.view')
            ->name('v1.expenses.attachment');
    });

    Route::get('/invoices/{invoice}/pdf', [BillingDocumentController::class, 'invoicePdf'])
        ->middleware('permission:invoices.view')
        ->name('v1.invoices.pdf');

    Route::get('/payments/{payment}/pdf', [BillingDocumentController::class, 'receiptPdf'])
        ->middleware('permission:invoices.view')
        ->name('v1.payments.pdf');

    Route::get('/billing/dashboard', BillingDashboardController::class)
        ->middleware('permission:expenses.view')
        ->name('v1.billing.dashboard');

});

// Public webhook endpoint (verified via HMAC signature, outside auth:sanctum)
Route::post('/webhooks/payments/{gateway}', [PaymentWebhookController::class, 'handle'])
    ->name('v1.webhooks.payments.handle');
