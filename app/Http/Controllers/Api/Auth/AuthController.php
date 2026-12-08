<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\User;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Tymon\JWTAuth\JWTGuard;

class AuthController extends Controller {
    // Register a new patient account and return a JWT access token.
    public function register(RegisterRequest $request): JsonResponse {
        $user = DB::transaction(function () use ($request): User {
            $patient = User::create($request->validated());
            $patient->assignRole('patient');

            return $patient;
        });

        /** @var JWTGuard $guard */
        $guard = auth('api');
        $token = $guard->login($user);

        $user->load(['roles', 'permissions']);

        return self::success(
            data: $this->formatTokenPayload($token, $user),
            message: 'Patient account registered successfully.',
            statusCode: 201
        );
    }

    // Authenticate a user and return a JWT access token.
    public function login(LoginRequest $request): JsonResponse {
        /** @var JWTGuard $guard */
        $guard = auth('api');

        $token = $guard->attempt($request->validated());

        if (! $token) {
            return self::error(
                message: 'Invalid email or password.',
                statusCode: 401
            );
        }

        /** @var User $user */
        $user = $guard->user();
        $user->load(['roles', 'permissions']);

        return self::success(
            data: $this->formatTokenPayload($token, $user),
            message: 'Logged in successfully.'
        );
    }

    // Return the currently authenticated user profile with roles and permissions.
    public function me(): JsonResponse {
        /** @var User $user */
        $user = auth('api')->user();
        $user->load(['roles', 'permissions']);

        return self::success(
            data: new UserResource($user),
            message: 'Authenticated user profile retrieved successfully.'
        );
    }

    // Refresh the current JWT access token.
    public function refresh(): JsonResponse {
        /** @var JWTGuard $guard */
        $guard = auth('api');
        $newToken = $guard->refresh();

        /** @var User $user */
        $user = $guard->user();
        $user->load(['roles', 'permissions']);

        return self::success(
            data: $this->formatTokenPayload($newToken, $user),
            message: 'Access token refreshed successfully.'
        );
    }

    // Invalidate the current JWT token and log the user out.
    public function logout(): JsonResponse {
        /** @var JWTGuard $guard */
        $guard = auth('api');
        $guard->logout();

        return self::success(
            data: null,
            message: 'Logged out successfully.'
        );
    }

    // Format the standard JWT authentication payload.
    private function formatTokenPayload(string $token, User $user): array {
        /** @var JWTGuard $guard */
        $guard = auth('api');

        return [
            'access_token' => $token,
            'token_type' => 'bearer',
            'expires_in' => $guard->factory()->getTTL() * 60,
            'user' => new UserResource($user),
        ];
    }
}