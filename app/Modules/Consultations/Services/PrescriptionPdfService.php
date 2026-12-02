<?php

declare(strict_types=1);

namespace App\Modules\Consultations\Services;

use App\Modules\Consultations\Models\Prescription;
use App\Modules\Settings\Services\SettingsService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;

class PrescriptionPdfService
{
    public function __construct(
        private readonly SettingsService $settingsService,
    ) {}

    public function download(Prescription $prescription): Response
    {
        $prescription->loadMissing(['patient', 'doctor.department', 'items']);

        $logoSetting = $this->settingsService->getString('hospital.logo_url', '');
        $logoSrc = null;
        if ($logoSetting !== '') {
            if (str_starts_with($logoSetting, 'data:image/') || filter_var($logoSetting, FILTER_VALIDATE_URL)) {
                $logoSrc = $logoSetting;
            } else {
                $relative = ltrim(preg_replace('#^/?storage/#', '', $logoSetting) ?? $logoSetting, '/');
                if (Storage::disk('public')->exists($relative)) {
                    $bytes = Storage::disk('public')->get($relative);
                    $mime = Storage::disk('public')->mimeType($relative) ?: 'image/png';
                    if ($bytes !== null) {
                        $logoSrc = 'data:'.$mime.';base64,'.base64_encode($bytes);
                    }
                }
            }
        }

        $hospital = [
            'name' => $this->settingsService->getString('hospital.name', 'MediCore Hospital'),
            'address' => $this->settingsService->getString('hospital.address', ''),
            'phone' => $this->settingsService->getString('hospital.phone', ''),
            'logo_src' => $logoSrc,
        ];

        $pdf = Pdf::loadView('billing.prescription', [
            'prescription' => $prescription,
            'hospital' => $hospital,
        ])->setPaper('a4');

        return $pdf->download("{$prescription->prescription_number}.pdf");
    }
}
