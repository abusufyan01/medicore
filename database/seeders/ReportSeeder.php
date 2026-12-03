<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Access\Models\Permission;
use App\Modules\Access\Models\Role;
use Illuminate\Database\Seeder;

class ReportSeeder extends Seeder
{
    public function run(): void
    {
        $dashView = Permission::firstOrCreate(['name' => 'dashboard.view'], ['group' => 'reports']);
        $reportsView = Permission::firstOrCreate(['name' => 'reports.view'], ['group' => 'reports']);

        foreach (['admin', 'doctor', 'receptionist', 'accountant', 'nurse', 'patient'] as $roleName) {
            $role = Role::where('name', $roleName)->first();
            $role?->permissions()->syncWithoutDetaching([$dashView->id]);
        }

        foreach (['admin', 'accountant'] as $reportRole) {
            $role = Role::where('name', $reportRole)->first();
            $role?->permissions()->syncWithoutDetaching([$reportsView->id]);
        }

        $opReport = Permission::firstOrCreate(['name' => 'reports.operational.view'], ['group' => 'reports']);
        $clinReport = Permission::firstOrCreate(['name' => 'reports.clinical.view'], ['group' => 'reports']);
        $finReport = Permission::firstOrCreate(['name' => 'reports.financial.view'], ['group' => 'reports']);
        $exportDownload = Permission::firstOrCreate(['name' => 'reports.export.download'], ['group' => 'reports']);

        Role::where('name', 'admin')->first()?->permissions()->syncWithoutDetaching([
            $opReport->id,
            $clinReport->id,
            $finReport->id,
            $exportDownload->id,
        ]);
        Role::where('name', 'receptionist')->first()?->permissions()->syncWithoutDetaching([$opReport->id, $exportDownload->id]);
        Role::where('name', 'doctor')->first()?->permissions()->syncWithoutDetaching([$clinReport->id, $exportDownload->id]);
        Role::where('name', 'accountant')->first()?->permissions()->syncWithoutDetaching([$finReport->id, $exportDownload->id]);

        
    }
}
