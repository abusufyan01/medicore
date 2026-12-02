<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Access\Models\Permission;
use App\Modules\Access\Models\Role;
use App\Modules\Admissions\Models\Bed;
use App\Modules\Admissions\Models\Ward;
use Illuminate\Database\Seeder;

class WardSeeder extends Seeder
{
    public function run(): void
    {
        $wardsView = Permission::firstOrCreate(['name' => 'wards.view'], ['group' => 'admissions']);
        $wardsManage = Permission::firstOrCreate(['name' => 'wards.manage'], ['group' => 'admissions']);
        $bedsView = Permission::firstOrCreate(['name' => 'beds.view'], ['group' => 'admissions']);
        $bedsManage = Permission::firstOrCreate(['name' => 'beds.manage'], ['group' => 'admissions']);

        $adminRole = Role::where('name', 'admin')->first();
        $adminRole?->permissions()->syncWithoutDetaching([$wardsView->id, $wardsManage->id, $bedsView->id, $bedsManage->id]);

        foreach (['doctor', 'nurse', 'receptionist'] as $staffRole) {
            $role = Role::where('name', $staffRole)->first();
            $role?->permissions()->syncWithoutDetaching([$wardsView->id, $bedsView->id]);
        }

        $sampleWards = [
            [
                'code' => 'WARD-GEN-A',
                'name' => 'General Medical Ward A',
                'type' => Ward::TYPE_GENERAL,
                'floor' => '1st Floor',
                'daily_rate' => '3500.00',
                'description' => 'Standard multi-bed general inpatient ward',
                'beds' => ['GEN-A-01', 'GEN-A-02', 'GEN-A-03', 'GEN-A-04'],
            ],
            [
                'code' => 'WARD-SEMI-B',
                'name' => 'Semi-Private Ward B',
                'type' => Ward::TYPE_SEMI_PRIVATE,
                'floor' => '2nd Floor',
                'daily_rate' => '6500.00',
                'description' => 'Twin-sharing semi-private inpatient rooms',
                'beds' => ['SEMI-B-01', 'SEMI-B-02'],
            ],
            [
                'code' => 'WARD-ICU-01',
                'name' => 'Intensive Care Unit (ICU)',
                'type' => Ward::TYPE_ICU,
                'floor' => '3rd Floor',
                'daily_rate' => '18000.00',
                'description' => '24/7 monitored critical care unit',
                'beds' => ['ICU-01', 'ICU-02'],
            ],
        ];

        foreach ($sampleWards as $wData) {
            $bedNumbers = $wData['beds'];
            unset($wData['beds']);

            $ward = Ward::firstOrCreate(
                ['code' => $wData['code']],
                array_merge($wData, ['is_active' => true])
            );

            foreach ($bedNumbers as $bedNum) {
                Bed::firstOrCreate(
                    ['ward_id' => $ward->id, 'bed_number' => $bedNum],
                    ['status' => Bed::STATUS_AVAILABLE, 'is_active' => true]
                );
            }
        }

        $admView = Permission::firstOrCreate(['name' => 'admissions.view'], ['group' => 'admissions']);
        $admCreate = Permission::firstOrCreate(['name' => 'admissions.create'], ['group' => 'admissions']);
        $admManage = Permission::firstOrCreate(['name' => 'admissions.manage'], ['group' => 'admissions']);

        $adminRole?->permissions()->syncWithoutDetaching([$admView->id, $admCreate->id, $admManage->id]);

        $receptionistRole = Role::where('name', 'receptionist')->first();
        $receptionistRole?->permissions()->syncWithoutDetaching([$admView->id, $admCreate->id]);

        $doctorRole = Role::where('name', 'doctor')->first();
        $doctorRole?->permissions()->syncWithoutDetaching([$admView->id, $admManage->id]);

        $nurseRole = Role::where('name', 'nurse')->first();
        $nurseRole?->permissions()->syncWithoutDetaching([$admView->id]);

        $patientRole = Role::where('name', 'patient')->first();
        $patientRole?->permissions()->syncWithoutDetaching([$admView->id]);
    }
}
