<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Services\BillingPdfService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Response;

class BillingDocumentController
{
    use AuthorizesRequests;

    public function __construct(
        private readonly BillingPdfService $pdfService,
    ) {}

    public function invoicePdf(Invoice $invoice): Response
    {
        $this->authorize('view', $invoice);

        return $this->pdfService->downloadInvoice($invoice);
    }

    public function receiptPdf(Payment $payment): Response
    {
        $payment->loadMissing('invoice.patient');

        $this->authorize('view', $payment->invoice);

        return $this->pdfService->downloadReceipt($payment);
    }
}
