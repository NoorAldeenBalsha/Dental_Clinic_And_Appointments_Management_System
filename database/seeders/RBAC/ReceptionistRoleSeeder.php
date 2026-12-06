<?php

namespace Database\Seeders\RBAC;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;

class ReceptionistRoleSeeder extends Seeder
{
    // Seed the Receptionist role (strictly excluded from medical-records permissions).
    public function run(): void {
        $role = Role::firstOrCreate([
            'name' => 'receptionist',
            'guard_name' => 'api',
        ]);

        $role->syncPermissions([
            'patients.view-all',
            'patients.create',
            'appointments.book-any',
            'appointments.view-all',
            'appointments.cancel-any',
            'appointments.mark-arrived',
            'appointments.mark-no-show',
        ]);
    }
}