<?php

declare(strict_types=1);

namespace App\Modules\Billing\Services;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Payment;
use App\Modules\Settings\Services\SettingsService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;

class BillingPdfService
{
    public function __construct(
        private readonly SettingsService $settingsService,
    ) {}

    public function downloadInvoice(Invoice $invoice): Response
    {
        $invoice->loadMissing(['patient', 'items']);
        $hospital = $this->hospitalBranding();

        $pdf = Pdf::loadView('billing.invoice', [
            'invoice' => $invoice,
            'hospital' => $hospital,
        ])->setPaper('a4');

        return $pdf->download("{$invoice->invoice_number}.pdf");
    }

    public function downloadReceipt(Payment $payment): Response
    {
        $payment->loadMissing(['invoice.patient']);
        $hospital = $this->hospitalBranding();

        $pdf = Pdf::loadView('billing.receipt', [
            'payment' => $payment,
            'invoice' => $payment->invoice,
            'hospital' => $hospital,
        ])->setPaper('a4');

        return $pdf->download("{$payment->payment_number}.pdf");
    }

    /**
     * @return array{name: string, address: string, phone: string, currency: string, logo_src: string|null}
     */
    private function hospitalBranding(): array
    {
        $name = $this->settingsService->getString('hospital.name', 'MediCore Hospital');
        $address = $this->settingsService->getString('hospital.address', '');
        $phone = $this->settingsService->getString('hospital.phone', '');
        $currency = $this->settingsService->getString('billing.currency', (string) config('hms.online_payments.currency', 'PKR'));

        $logoSetting = $this->settingsService->getString('hospital.logo_url', '');
        $logoSrc = $this->resolveLogoDataUri($logoSetting);

        return [
            'name' => $name,
            'address' => $address,
            'phone' => $phone,
            'currency' => $currency,
            'logo_src' => $logoSrc,
        ];
    }

    private function resolveLogoDataUri(string $logoSetting): ?string
    {
        $trimmed = trim($logoSetting);
        if ($trimmed === '') {
            return null;
        }

        if (str_starts_with($trimmed, 'data:image/')) {
            return $trimmed;
        }

        // Resolve local storage path (e.g., "branding/logo.png") into base64 data URI for DomPDF
        $relative = ltrim(preg_replace('#^/?storage/#', '', $trimmed) ?? $trimmed, '/');
        if (Storage::disk('public')->exists($relative)) {
            $bytes = Storage::disk('public')->get($relative);
            $mime = Storage::disk('public')->mimeType($relative) ?: 'image/png';
            if ($bytes !== null) {
                return 'data:'.$mime.';base64,'.base64_encode($bytes);
            }
        }

        if (filter_var($trimmed, FILTER_VALIDATE_URL)) {
            return $trimmed;
        }

        return null;
    }
}
