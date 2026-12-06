<?php

namespace App\Http\Controllers\Api\RBAC;

use App\Http\Controllers\Controller;
use App\Http\Requests\RBAC\AssignUserRoleRequest;
use App\Http\Requests\RBAC\RolePermissionsRequest;
use App\Http\Requests\RBAC\StoreRoleRequest;
use App\Http\Requests\RBAC\UpdateRoleRequest;
use App\Http\Resources\PermissionResource;
use App\Http\Resources\RoleResource;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\RBAC\RoleService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Spatie\Permission\Models\Role;

class RoleController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly RoleService $roleService
    ) {}

    // Display all roles with optional search & permission filter.
    public function index(Request $request): JsonResponse {
        $roles = $this->roleService->listRoles(
            search: $request->query('search'),
            permission: $request->query('permission')
        );

        return $this->successResponse(
            data: RoleResource::collection($roles),
            message: 'Roles retrieved successfully.'
        );
    }

    // Display a specific role with its assigned permissions.
    public function show(Role $role): JsonResponse {
        $role->load('permissions:id,name,guard_name')->loadCount('permissions');

        return $this->successResponse(
            data: new RoleResource($role),
            message: 'Role details retrieved successfully.'
        );
    }

    // Display all permissions belonging to a specific role.
    public function permissions(Role $role): JsonResponse {
        $role->load('permissions:id,name,guard_name');

        return $this->successResponse(
            data: [
                'role' => [
                    'id' => $role->id,
                    'name' => $role->name,
                ],
                'permissions' => PermissionResource::collection($role->permissions),
            ],
            message: 'Role permissions retrieved successfully.'
        );
    }

    //Create a new dynamic role with initial permissions.
    public function store(StoreRoleRequest $request): JsonResponse {
        $validated = $request->validated();

        $role = $this->roleService->createRole(
            name: $validated['name'],
            permissions: $validated['permissions']
        );

        return $this->successResponse(
            data: new RoleResource($role),
            message: 'Role created successfully.',
            statusCode: 201
        );
    }

    // Update an existing role's name and/or permissions.
    public function update(UpdateRoleRequest $request, Role $role): JsonResponse {
        $updatedRole = $this->roleService->updateRole($role, $request->validated());

        return $this->successResponse(
            data: new RoleResource($updatedRole),
            message: 'Role updated successfully.'
        );
    }

    // Delete a dynamic role.
    public function destroy(Role $role): JsonResponse  {
        $this->roleService->deleteRole($role);

        return $this->successResponse(
            data: null,
            message: 'Role deleted successfully.'
        );
    }

    // Grant additional permissions to a role.
    public function assignPermissions(RolePermissionsRequest $request, Role $role): JsonResponse {
        $updatedRole = $this->roleService->assignPermissions(
            role: $role,
            permissions: $request->validated('permissions')
        );

        return $this->successResponse(
            data: new RoleResource($updatedRole),
            message: 'Permissions assigned to role successfully.'
        );
    }

    // Revoke specific permissions from a role.
    public function removePermissions(RolePermissionsRequest $request, Role $role): JsonResponse {
        $updatedRole = $this->roleService->revokePermissions(
            role: $role,
            permissions: $request->validated('permissions')
        );

        return $this->successResponse(
            data: new RoleResource($updatedRole),
            message: 'Permissions revoked from role successfully.'
        );
    }

    // Assign a role to a specific user.
    public function assignToUser(AssignUserRoleRequest $request, User $user): JsonResponse {
        $updatedUser = $this->roleService->assignRoleToUser(
            user: $user,
            roleName: $request->validated('role')
        );

        return $this->successResponse(
            data: new UserResource($updatedUser),
            message: 'Role assigned to user successfully.'
        );
    }
}