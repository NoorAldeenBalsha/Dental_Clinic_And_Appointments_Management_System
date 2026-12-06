<?php

namespace Database\Seeders\RBAC;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;

class DoctorRoleSeeder extends Seeder
{
    // Seed the Doctor role with clinical and own-appointment permissions.
    public function run(): void {
        $role = Role::firstOrCreate([
            'name' => 'doctor',
            'guard_name' => 'api',
        ]);

        $role->syncPermissions([
            'appointments.view-own',
            'appointments.mark-no-show',
            'appointments.complete',
            'medical-records.view',
            'medical-records.write',
        ]);
    }
}