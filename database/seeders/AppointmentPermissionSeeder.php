<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Access\Models\Permission;
use App\Modules\Access\Models\Role;
use Illuminate\Database\Seeder;

class AppointmentPermissionSeeder extends Seeder
{
    public function run(): void
    {
        $aptView = Permission::firstOrCreate(['name' => 'appointments.view'], ['group' => 'appointments']);
        $aptCreate = Permission::firstOrCreate(['name' => 'appointments.create'], ['group' => 'appointments']);
        $aptManage = Permission::firstOrCreate(['name' => 'appointments.manage'], ['group' => 'appointments']);

        foreach (['admin', 'receptionist'] as $staffRole) {
            $role = Role::where('name', $staffRole)->first();
            $role?->permissions()->syncWithoutDetaching([$aptView->id, $aptCreate->id, $aptManage->id]);
        }

        $doctorRole = Role::where('name', 'doctor')->first();
        $doctorRole?->permissions()->syncWithoutDetaching([$aptView->id, $aptManage->id]);

        $patientRole = Role::where('name', 'patient')->first();
        $patientRole?->permissions()->syncWithoutDetaching([$aptView->id, $aptCreate->id]);
    }
}
