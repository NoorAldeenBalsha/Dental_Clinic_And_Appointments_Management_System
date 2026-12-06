<?php

namespace Database\Seeders;

use Database\Seeders\RBAC\AdminRoleSeeder;
use Database\Seeders\RBAC\DoctorRoleSeeder;
use Database\Seeders\RBAC\PatientRoleSeeder;
use Database\Seeders\RBAC\PermissionSeeder;
use Database\Seeders\RBAC\ReceptionistRoleSeeder;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    // Seed the application's database in strict dependency order.
    public function run(): void {
        $this->call([
            PermissionSeeder::class,
            AdminRoleSeeder::class,
            ReceptionistRoleSeeder::class,
            DoctorRoleSeeder::class,
            PatientRoleSeeder::class,
            ClinicDemoSeeder::class,
        ]);
    }
}