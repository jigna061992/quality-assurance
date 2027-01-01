<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database. The demo seeders do nothing outside local and testing.
     */
    public function run(): void
    {
        $this->call([
            RolePermissionSeeder::class,
            IndustryTemplateSeeder::class,
            SteelBracketMachineGroupSeeder::class,
            SteelBracketMachineTypeSeeder::class,
            SteelBracketProcessSeeder::class,
            SteelBracketProcessMachineSeeder::class,
            DefectSeeder::class,
            DemoUserSeeder::class,
            DemoMasterDataSeeder::class,
            DemoInspectionPlanSeeder::class,
            DemoBomSeeder::class,
        ]);
    }
}
