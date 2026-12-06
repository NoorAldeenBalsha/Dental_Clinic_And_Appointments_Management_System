<?php

namespace App\Http\Controllers\Api\RBAC;

use App\Http\Controllers\Controller;
use App\Http\Resources\PermissionResource;
use App\Services\RBAC\RoleService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PermissionController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly RoleService $roleService
    ) {}

    // Display all available system permissions with optional search & module group filter.
    public function index(Request $request): JsonResponse {
        $permissions = $this->roleService->listPermissions(
            search: $request->query('search'),
            group: $request->query('group')
        );

        return $this->successResponse(
            data: PermissionResource::collection($permissions),
            message: 'Permissions retrieved successfully.'
        );
    }
}