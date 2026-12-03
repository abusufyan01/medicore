<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Access\Models\Permission;
use App\Modules\Access\Models\Role;
use Illuminate\Database\Seeder;

class NotificationSeeder extends Seeder
{
    public function run(): void
    {
        $viewPerm = Permission::firstOrCreate(['name' => 'notifications.view'], ['group' => 'notifications']);
        $managePerm = Permission::firstOrCreate(['name' => 'notifications.manage'], ['group' => 'notifications']);

        $adminRole = Role::where('name', 'admin')->first();
        $adminRole?->permissions()->syncWithoutDetaching([$viewPerm->id, $managePerm->id]);

        foreach (['doctor', 'nurse', 'receptionist', 'accountant', 'patient'] as $roleName) {
            $role = Role::where('name', $roleName)->first();
            $role?->permissions()->syncWithoutDetaching([$viewPerm->id]);
        }
    }
}
