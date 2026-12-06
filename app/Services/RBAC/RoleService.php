<?php

namespace App\Services\RBAC;

use App\Exceptions\BusinessRuleException;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RoleService
{
    private const PRIMARY_ADMIN_ROLE = 'admin';
    private const PRIMARY_ADMIN_EMAIL = 'admin@clinic.com';

    /**
     * List all roles for the API guard with optional search and permission filtering.
     *
     * @return Collection<int, Role>
     */
    public function listRoles(?string $search = null, ?string $permission = null): Collection {
        return Role::query()
            ->where('guard_name', 'api')
            ->with('permissions:id,name,guard_name')
            ->withCount('permissions')
            ->when($search, fn ($query) => $query->where('name', 'like', "%{$search}%"))
            ->when($permission, fn ($query) => $query->whereHas(
                'permissions',
                fn ($q) => $q->where('name', $permission)
            ))
            ->orderBy('id')
            ->get();
    }

    /**
     * List all available permissions for the API guard with optional search and group prefix filter.
     *
     * @return Collection<int, Permission>
     */
    public function listPermissions(?string $search = null, ?string $group = null): Collection {
        return Permission::query()
            ->where('guard_name', 'api')
            ->when($search, fn ($query) => $query->where('name', 'like', "%{$search}%"))
            ->when($group, fn ($query) => $query->where('name', 'like', "{$group}.%"))
            ->orderBy('name')
            ->get();
    }

    /**
     * Create a new dynamic role and assign its initial permissions.
     *
     * @param  array<int, string>  $permissions
     */
    public function createRole(string $name, array $permissions): Role {
        return DB::transaction(function () use ($name, $permissions): Role {
            $role = Role::create([
                'name' => $name,
                'guard_name' => 'api',
            ]);

            $role->syncPermissions($permissions);

            return $role->load('permissions:id,name,guard_name')->loadCount('permissions');
        });
    }

    /**
     * Update a role's name and/or replace its permissions (protects primary admin role).
     *
     * @param  array<string, mixed>  $data
     * @throws BusinessRuleException
     */
    public function updateRole(Role $role, array $data): Role {
        $this->ensureNotPrimaryAdminRole($role, 'The primary Admin role cannot be modified.');

        return DB::transaction(function () use ($role, $data): Role {
            if (isset($data['name'])) {
                $role->update(['name' => $data['name']]);
            }

            if (isset($data['permissions'])) {
                $role->syncPermissions($data['permissions']);
            }

            return $role->load('permissions:id,name,guard_name')->loadCount('permissions');
        });
    }

    /**
     * Delete a dynamic role (protects primary admin role and roles currently assigned to users).
     *
     * @throws BusinessRuleException
     */
    public function deleteRole(Role $role): void {
        $this->ensureNotPrimaryAdminRole($role, 'The primary Admin role cannot be deleted.');

        if ($role->users()->exists()) {
            throw new BusinessRuleException(
                'Cannot delete a role that is currently assigned to one or more users.',
                422
            );
        }

        $role->delete();
    }

    /**
     * Grant additional permissions to an existing role without removing current ones.
     *
     * @param  array<int, string>  $permissions
     */
    public function assignPermissions(Role $role, array $permissions): Role {
        $role->givePermissionTo($permissions);

        return $role->load('permissions:id,name,guard_name')->loadCount('permissions');
    }

    /**
     * Revoke specific permissions from an existing role (protects primary admin role).
     *
     * @param  array<int, string>  $permissions
     * @throws BusinessRuleException
     */
    public function revokePermissions(Role $role, array $permissions): Role {
        $this->ensureNotPrimaryAdminRole($role, 'Permissions cannot be revoked from the primary Admin role.');

        $role->revokePermissionTo($permissions);

        return $role->load('permissions:id,name,guard_name')->loadCount('permissions');
    }

    /**
     * Assign a role to a user (protects the primary super-admin account from demotion).
     *
     * @throws BusinessRuleException
     */
    public function assignRoleToUser(User $user, string $roleName): User {
        if ($user->email === self::PRIMARY_ADMIN_EMAIL && $roleName !== self::PRIMARY_ADMIN_ROLE) {
            throw new BusinessRuleException(
                'The primary Admin account cannot be reassigned to another role.',
                403
            );
        }

        if ($user->hasRole(self::PRIMARY_ADMIN_ROLE) && $roleName !== self::PRIMARY_ADMIN_ROLE) {
            $adminCount = User::role(self::PRIMARY_ADMIN_ROLE, 'api')->count();
            if ($adminCount <= 1) {
                throw new BusinessRuleException(
                    'Cannot remove the Admin role from the last remaining administrator.',
                    403
                );
            }
        }

        $user->syncRoles([$roleName]);

        return $user->load(['roles', 'permissions']);
    }

    /**
     * Guard against modifying or deleting the primary admin role.
     *
     * @throws BusinessRuleException
     */
    private function ensureNotPrimaryAdminRole(Role $role, string $message): void {
        if ($role->name === self::PRIMARY_ADMIN_ROLE) {
            throw new BusinessRuleException($message, 403);
        }
    }
}