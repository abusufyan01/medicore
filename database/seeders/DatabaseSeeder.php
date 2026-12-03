<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RbacSeeder::class,
            SystemDefaultsSeeder::class,
            DepartmentSpecializationSeeder::class,
            BillingServiceSeeder::class,
            AppointmentPermissionSeeder::class,
            ConsultationSeeder::class,
            WardSeeder::class,
            NotificationSeeder::class,
            ReportSeeder::class,
        ]);
    }
}
