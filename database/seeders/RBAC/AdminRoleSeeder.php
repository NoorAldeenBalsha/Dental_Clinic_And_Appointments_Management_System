<?php

namespace Database\Seeders\RBAC;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;

class AdminRoleSeeder extends Seeder
{
    // Seed the primary Admin role and its administrative permissions.
    public function run(): void {
        $role = Role::firstOrCreate([
            'name' => 'admin',
            'guard_name' => 'api',
        ]);

        $role->syncPermissions([
            'roles.view-all',
            'roles.view',
            'roles.create',
            'roles.update',
            'roles.delete',
            'roles.view-permissions',
            'roles.assign-permission',
            'roles.remove-permission',
            'permissions.view-all',
            'users.assign-role',
            'specialties.create',
            'specialties.update',
            'specialties.delete',
            'doctors.create',
            'doctors.update',
            'doctors.delete',
            'doctors.sync-specialties',
            'doctors.manage-schedules',
            'patients.view-all',
            'patients.create',
            'patients.unrestrict',
            'appointments.book-any',
            'appointments.view-own',
            'appointments.view-all',
            'appointments.cancel-any',
            'appointments.mark-arrived',
            'appointments.mark-no-show',
            'medical-records.view',
        ]);
    }
}