<?php

namespace Database\Seeders\RBAC;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;

class PatientRoleSeeder extends Seeder
{
    //Seed the Patient role for self-service booking and viewing own records.
    public function run(): void {
        $role = Role::firstOrCreate([
            'name' => 'patient',
            'guard_name' => 'api',
        ]);

        $role->syncPermissions([
            'appointments.book-self',
            'appointments.view-own',
            'appointments.cancel-own',
            'medical-records.view',
        ]);
    }
}