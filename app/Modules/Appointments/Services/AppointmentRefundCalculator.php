<?php

declare(strict_types=1);

namespace App\Modules\Appointments\Services;

use App\Modules\Settings\Services\SettingsService;
use Illuminate\Support\Carbon;

class AppointmentRefundCalculator
{
    public function __construct(
        private readonly SettingsService $settingsService,
    ) {}

    /**
     * Calculate the refundable percentage and amount for an appointment cancellation.
     *
     * @return array{percentage: int, refund_amount: string, hours_until_appointment: float}
     */
    public function calculate(
        float $paidAmount,
        Carbon $appointmentStart,
        Carbon $cancelledAt,
        string $cancelledBySide = 'patient'
    ): array {
        $cleanPaid = max(0.0, round($paidAmount, 2));
        $hoursUntil = round($cancelledAt->diffInMinutes($appointmentStart, false) / 60.0, 2);

        if ($cleanPaid <= 0.0) {
            return [
                'percentage' => 0,
                'refund_amount' => '0.00',
                'hours_until_appointment' => $hoursUntil,
            ];
        }

        if ($cancelledBySide === 'hospital') {
            $pct = $this->settingsService->getInt('appointments.hospital_cancel_refund_percent', 100);
        } else {
            $fullRefundHours = $this->settingsService->getFloat('appointments.refund_full_hours', 24.0);
            $partialRefundHours = $this->settingsService->getFloat('appointments.refund_partial_hours', 2.0);
            $fullPercent = $this->settingsService->getInt('appointments.refund_full_percent', 100);
            $partialPercent = $this->settingsService->getInt('appointments.refund_partial_percent', 50);

            if ($hoursUntil >= $fullRefundHours) {
                $pct = $fullPercent;
            } elseif ($hoursUntil >= $partialRefundHours) {
                $pct = $partialPercent;
            } else {
                $pct = 0;
            }
        }

        $refundAmount = round($cleanPaid * ($pct / 100.0), 2);

        return [
            'percentage' => $pct,
            'refund_amount' => number_format($refundAmount, 2, '.', ''),
            'hours_until_appointment' => $hoursUntil,
        ];
    }
}
