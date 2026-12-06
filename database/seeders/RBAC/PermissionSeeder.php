<?php

namespace Database\Seeders\RBAC;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

class PermissionSeeder extends Seeder
{
    // Seed all granular system permissions for the API guard.
    public function run(): void {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $permissions = [
            // Dynamic Roles & Permissions Management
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

            // Specialties Management
            'specialties.create',
            'specialties.update',
            'specialties.delete',

            // Doctors & Schedules Management
            'doctors.create',
            'doctors.update',
            'doctors.delete',
            'doctors.sync-specialties',
            'doctors.manage-schedules',

            // Patients Management
            'patients.view-all',
            'patients.create',
            'patients.unrestrict',

            // Appointments Management
            'appointments.book-self',
            'appointments.book-any',
            'appointments.view-own',
            'appointments.view-all',
            'appointments.cancel-own',
            'appointments.cancel-any',
            'appointments.mark-arrived',
            'appointments.mark-no-show',
            'appointments.complete',

            // Medical Records Management
            'medical-records.view',
            'medical-records.write',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate([
                'name' => $permission,
                'guard_name' => 'api',
            ]);
        }
    }
}