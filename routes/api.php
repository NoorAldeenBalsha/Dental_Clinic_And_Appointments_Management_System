<?php

use App\Http\Controllers\Api\Auth\AuthController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\RBAC\PermissionController;
use App\Http\Controllers\Api\RBAC\RoleController;

// Public Authentication Routes
Route::prefix('auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);

    // Protected Authentication Routes
    Route::middleware('auth:api')->group(function () {
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/refresh', [AuthController::class, 'refresh']);
        Route::post('/logout', [AuthController::class, 'logout']);
    });
});

// Dynamic Roles & Permissions Management (RBAC)
Route::middleware('auth:api')->group(function () {
    Route::get('/permissions', [PermissionController::class, 'index'])
        ->middleware('permission:permissions.view-all');

    Route::prefix('roles')->group(function () {
        Route::get('/', [RoleController::class, 'index'])
            ->middleware('permission:roles.view-all');
        Route::post('/', [RoleController::class, 'store'])
            ->middleware('permission:roles.create');
        Route::get('/{role}', [RoleController::class, 'show'])
            ->middleware('permission:roles.view');
        Route::put('/{role}', [RoleController::class, 'update'])
            ->middleware('permission:roles.update');
        Route::delete('/{role}', [RoleController::class, 'destroy'])
            ->middleware('permission:roles.delete');

        Route::get('/{role}/permissions', [RoleController::class, 'permissions'])
            ->middleware('permission:roles.view-permissions');
        Route::post('/{role}/permissions', [RoleController::class, 'assignPermissions'])
            ->middleware('permission:roles.assign-permission');
        Route::delete('/{role}/permissions', [RoleController::class, 'removePermissions'])
            ->middleware('permission:roles.remove-permission');
    });

    Route::post('/users/{user}/assign-role', [RoleController::class, 'assignToUser'])
        ->middleware('permission:users.assign-role');
});