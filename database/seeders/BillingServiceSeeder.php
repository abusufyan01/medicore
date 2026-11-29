<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Access\Models\Permission;
use App\Modules\Access\Models\Role;
use App\Modules\Billing\Models\ExpenseCategory;
use App\Modules\Billing\Models\Service;
use Illuminate\Database\Seeder;

class BillingServiceSeeder extends Seeder
{
    public function run(): void
    {
        $viewServices = Permission::firstOrCreate(['name' => 'services.view'], ['group' => 'billing']);
        $manageServices = Permission::firstOrCreate(['name' => 'services.manage'], ['group' => 'billing']);

        // All roles can read; only Admin and Accountant can manage
        foreach (['admin', 'receptionist', 'doctor', 'accountant', 'patient'] as $roleName) {
            $role = Role::where('name', $roleName)->first();
            if ($role !== null) {
                $role->permissions()->syncWithoutDetaching([$viewServices->id]);
            }
        }

        foreach (['admin', 'accountant'] as $managerRoleName) {
            $role = Role::where('name', $managerRoleName)->first();
            if ($role !== null) {
                $role->permissions()->syncWithoutDetaching([$manageServices->id]);
            }
        }

        $starterServices = [
            [
                'code' => 'CONS-GEN',
                'name' => 'General Outpatient Consultation',
                'category' => 'consultation',
                'price' => '1500.00',
                'tax_rate' => '0.00',
                'description' => 'Standard outpatient physician consultation visit',
            ],
            [
                'code' => 'CONS-SPEC',
                'name' => 'Specialist Outpatient Consultation',
                'category' => 'consultation',
                'price' => '2500.00',
                'tax_rate' => '0.00',
                'description' => 'Specialist or senior consultant outpatient visit',
            ],
            [
                'code' => 'CONS-FU',
                'name' => 'Follow-Up Consultation',
                'category' => 'consultation',
                'price' => '800.00',
                'tax_rate' => '0.00',
                'description' => 'Follow-up consultation within 7 days of initial visit',
            ],
            [
                'code' => 'BED-WARD',
                'name' => 'General Ward Bed (Per Day)',
                'category' => 'bed',
                'price' => '3000.00',
                'tax_rate' => '0.00',
                'description' => 'Daily shared ward bed and routine nursing care charge',
            ],
            [
                'code' => 'BED-SEMI',
                'name' => 'Semi-Private Room Bed (Per Day)',
                'category' => 'bed',
                'price' => '6000.00',
                'tax_rate' => '0.00',
                'description' => 'Daily semi-private room accommodation and nursing care',
            ],
            [
                'code' => 'BED-PRIV',
                'name' => 'Private Room Bed (Per Day)',
                'category' => 'bed',
                'price' => '10000.00',
                'tax_rate' => '0.00',
                'description' => 'Daily single private room accommodation',
            ],
            [
                'code' => 'BED-ICU',
                'name' => 'ICU Bed & Monitoring (Per Day)',
                'category' => 'bed',
                'price' => '18000.00',
                'tax_rate' => '0.00',
                'description' => 'Daily Intensive Care Unit bed with continuous vital monitoring',
            ],
        ];

        foreach ($starterServices as $item) {
            Service::firstOrCreate(
                ['code' => $item['code']],
                [
                    'name' => $item['name'],
                    'category' => $item['category'],
                    'price' => $item['price'],
                    'tax_rate' => $item['tax_rate'],
                    'description' => $item['description'],
                    'is_active' => true,
                ]
            );
        }

        $invView = Permission::firstOrCreate(['name' => 'invoices.view'], ['group' => 'billing']);
        $invCreate = Permission::firstOrCreate(['name' => 'invoices.create'], ['group' => 'billing']);
        $invUpdate = Permission::firstOrCreate(['name' => 'invoices.update'], ['group' => 'billing']);
        $invIssue = Permission::firstOrCreate(['name' => 'invoices.issue'], ['group' => 'billing']);
        $invCancel = Permission::firstOrCreate(['name' => 'invoices.cancel'], ['group' => 'billing']);

        foreach (['admin', 'accountant'] as $fullBillingRole) {
            $role = Role::where('name', $fullBillingRole)->first();
            $role?->permissions()->syncWithoutDetaching([
                $invView->id, $invCreate->id, $invUpdate->id, $invIssue->id, $invCancel->id,
            ]);
        }

        $receptionistRole = Role::where('name', 'receptionist')->first();
        $receptionistRole?->permissions()->syncWithoutDetaching([
            $invView->id, $invCreate->id, $invUpdate->id, $invIssue->id,
        ]);

        $patientRole = Role::where('name', 'patient')->first();
        $patientRole?->permissions()->syncWithoutDetaching([$invView->id]);

        $payCreate = Permission::firstOrCreate(['name' => 'payments.create'], ['group' => 'billing']);

        foreach (['admin', 'accountant', 'receptionist'] as $cashierRoleName) {
            $role = Role::where('name', $cashierRoleName)->first();
            $role?->permissions()->syncWithoutDetaching([$payCreate->id]);
        }

        $payRefund = Permission::firstOrCreate(['name' => 'payments.refund'], ['group' => 'billing']);
        $payApproveRefund = Permission::firstOrCreate(['name' => 'payments.approve_refund'], ['group' => 'billing']);

        foreach (['admin', 'accountant', 'receptionist'] as $refundRequesterRole) {
            $role = Role::where('name', $refundRequesterRole)->first();
            $role?->permissions()->syncWithoutDetaching([$payRefund->id]);
        }

        $adminRole = Role::where('name', 'admin')->first();
        $adminRole?->permissions()->syncWithoutDetaching([$payApproveRefund->id]);

        $expView = Permission::firstOrCreate(['name' => 'expenses.view'], ['group' => 'billing']);
        $expManage = Permission::firstOrCreate(['name' => 'expenses.manage'], ['group' => 'billing']);

        foreach (['admin', 'accountant'] as $financeRoleName) {
            $role = Role::where('name', $financeRoleName)->first();
            $role?->permissions()->syncWithoutDetaching([$expView->id, $expManage->id]);
        }

        $expenseCategories = [
            ['code' => 'MED-SUP', 'name' => 'Medical & Surgical Supplies', 'description' => 'Consumables, syringes, gloves, and ward supplies'],
            ['code' => 'UTIL', 'name' => 'Utilities & Telecom', 'description' => 'Electricity, gas, water, generator fuel, and internet'],
            ['code' => 'EQUIP', 'name' => 'Equipment Maintenance', 'description' => 'Calibration, servicing, and repairs of medical devices'],
            ['code' => 'ADMIN', 'name' => 'Office & Administration', 'description' => 'Stationery, printing, cleaning, and facility operations'],
            ['code' => 'OTHER', 'name' => 'Miscellaneous Operational Expense', 'description' => 'Other approved hospital operational expenses'],
        ];

        foreach ($expenseCategories as $cat) {
            ExpenseCategory::firstOrCreate(
                ['code' => $cat['code']],
                ['name' => $cat['name'], 'description' => $cat['description'], 'is_active' => true]
            );
        }
    }
}
