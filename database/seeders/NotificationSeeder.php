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
        $managePermission = Permission::firstOrCreate(
            ['name' => 'notifications.manage'],
            ['group' => 'notifications']
        );

        $adminRole = Role::where('name', 'admin')->first();
        $adminRole?->permissions()->syncWithoutDetaching([$managePermission->id]);
    }
}
