<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Settings\Models\Setting;
use App\Shared\Sequences\Sequence;
use Illuminate\Database\Seeder;

class SystemDefaultsSeeder extends Seeder
{
    public function run(): void
    {
        $sequences = [
            ['name' => 'patient', 'prefix' => 'P', 'padding' => 6, 'include_year' => true],
            ['name' => 'appointment', 'prefix' => 'APT', 'padding' => 6, 'include_year' => true],
            ['name' => 'consultation', 'prefix' => 'CON', 'padding' => 6, 'include_year' => true],
            ['name' => 'prescription', 'prefix' => 'RX', 'padding' => 6, 'include_year' => true],
            ['name' => 'invoice', 'prefix' => 'INV', 'padding' => 6, 'include_year' => true],
            ['name' => 'payment', 'prefix' => 'PAY', 'padding' => 6, 'include_year' => true],
            ['name' => 'expense', 'prefix' => 'EXP', 'padding' => 6, 'include_year' => true],
            ['name' => 'admission', 'prefix' => 'ADM', 'padding' => 6, 'include_year' => true],
            ['name' => 'medical_record', 'prefix' => 'MR', 'padding' => 6, 'include_year' => true],
            ['name' => 'report_export', 'prefix' => 'RPT', 'padding' => 6, 'include_year' => true],
        ];

        foreach ($sequences as $seq) {
            Sequence::firstOrCreate(
                ['name' => $seq['name']],
                [
                    'prefix' => $seq['prefix'],
                    'current_value' => 0,
                    'padding' => $seq['padding'],
                    'include_year' => $seq['include_year'],
                    'last_year' => (int) now()->utc()->format('Y'),
                ]
            );
        }

        $settings = [
            ['key' => 'hospital.name', 'value' => 'MediCore General Hospital', 'type' => 'string', 'group' => 'general', 'description' => 'Official hospital name shown on invoices and prescriptions'],
            ['key' => 'hospital.currency', 'value' => 'PKR', 'type' => 'string', 'group' => 'billing', 'description' => 'Default billing currency code'],
            ['key' => 'billing.default_tax_rate', 'value' => '0', 'type' => 'float', 'group' => 'billing', 'description' => 'Default tax percentage applied to new invoice items'],
            ['key' => 'appointments.slot_duration_minutes', 'value' => '15', 'type' => 'int', 'group' => 'appointments', 'description' => 'Default consultation slot length in minutes'],
            ['key' => 'appointments.cancel_cutoff_hours', 'value' => '2', 'type' => 'int', 'group' => 'appointments', 'description' => 'Minimum hours before appointment start when patient cancellation is allowed'],
            ['key' => 'appointments.max_active_per_patient', 'value' => '3', 'type' => 'int', 'group' => 'appointments', 'description' => 'Maximum concurrent upcoming appointments allowed per patient'],
            ['key' => 'billing.discount_approval_limit', 'value' => '1000', 'type' => 'float', 'group' => 'billing', 'description' => 'Maximum invoice discount amount staff can apply without Admin approval'],
            ['key' => 'billing.refund_approval_limit', 'value' => '5000', 'type' => 'float', 'group' => 'billing', 'description' => 'Maximum refund amount staff can issue without Admin approval'],
            ['key' => 'appointments.hold_minutes', 'value' => '15', 'type' => 'integer', 'group' => 'appointments', 'description' => 'Minutes to hold an unpaid pending_payment appointment slot'],
            ['key' => 'appointments.max_pending_holds', 'value' => '2', 'type' => 'integer', 'group' => 'appointments', 'description' => 'Maximum concurrent unpaid pending appointments per patient'],
            ['key' => 'appointments.patient_cancel_cutoff_hours', 'value' => '2', 'type' => 'float', 'group' => 'appointments', 'description' => 'Minimum hours before appointment that patients can self-cancel or reschedule'],
            ['key' => 'appointments.refund_full_hours', 'value' => '24', 'type' => 'float', 'group' => 'appointments', 'description' => 'Hours before appointment required for 100% patient cancellation refund'],
            ['key' => 'appointments.refund_partial_hours', 'value' => '2', 'type' => 'float', 'group' => 'appointments', 'description' => 'Hours before appointment required for 50% patient cancellation refund'],
            ['key' => 'appointments.refund_full_percent', 'value' => '100', 'type' => 'integer', 'group' => 'appointments', 'description' => 'Refund percentage at or above full-refund threshold'],
            ['key' => 'appointments.refund_partial_percent', 'value' => '50', 'type' => 'integer', 'group' => 'appointments', 'description' => 'Refund percentage between partial and full-refund thresholds'],
            ['key' => 'appointments.hospital_cancel_refund_percent', 'value' => '100', 'type' => 'integer', 'group' => 'appointments', 'description' => 'Refund percentage when cancelled by the hospital'],
            ['key' => 'appointments.no_show_grace_minutes', 'value' => '30', 'type' => 'integer', 'group' => 'appointments', 'description' => 'Minutes after appointment end time before unarrived appointments are automatically marked no_show'],

        ];

        foreach ($settings as $item) {
            Setting::firstOrCreate(
                ['key' => $item['key']],
                [
                    'value' => $item['value'],
                    'type' => $item['type'],
                    'group' => $item['group'],
                    'description' => $item['description'],
                ]
            );
        }
    }
}
