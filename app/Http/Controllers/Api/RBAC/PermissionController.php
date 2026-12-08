<?php

namespace App\Http\Controllers\Api\RBAC;

use App\Http\Controllers\Controller;
use App\Http\Resources\PermissionResource;
use App\Services\RBAC\RoleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PermissionController extends Controller
{

    public function __construct(
        private readonly RoleService $roleService
    ) {}

    // Display all available system permissions with optional search & module group filter.
    public function index(Request $request): JsonResponse {
        $permissions = $this->roleService->listPermissions(
            search: $request->query('search'),
            group: $request->query('group')
        );

        return self::success(
            data: PermissionResource::collection($permissions),
            message: 'Permissions retrieved successfully.'
        );
    }
}