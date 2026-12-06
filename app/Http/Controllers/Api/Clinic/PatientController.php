<?php

namespace App\Http\Controllers\Api\Clinic;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Clinic\StorePatientRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Traits\ApiResponse;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PatientController extends Controller
{
    use ApiResponse;

    // List or search patients (for Receptionist & Admin).
    public function index(Request $request): JsonResponse {
        $search = $request->query('search');
        $restrictedOnly = $request->boolean('restricted');

        $patients = User::query()
            ->role('patient', 'api')
            ->when($search, function ($query) use ($search): void {
                $query->where(function ($q) use ($search): void {
                    $q->where('first_name', 'like', "%{$search}%")
                        ->orWhere('last_name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%");
                });
            })
            ->when($restrictedOnly, fn ($query) => $query->whereNotNull('restricted_until')->where('restricted_until', '>', Carbon::now()))
            ->orderByDesc('id')
            ->get();

        return $this->successResponse(
            data: UserResource::collection($patients),
            message: 'Patients retrieved successfully.'
        );
    }

    // Register a new walk-in patient account on behalf of a patient (Receptionist & Admin).
    public function store(StorePatientRequest $request): JsonResponse {
        $validated = $request->validated();

        $patient = DB::transaction(function () use ($validated): User {
            $user = User::create([
                'first_name' => $validated['first_name'],
                'last_name' => $validated['last_name'],
                'email' => $validated['email'],
                'phone' => $validated['phone'],
                'age' => $validated['age'],
                'gender' => $validated['gender'],
                'password' => $validated['password'] ?? Str::random(12),
            ]);

            $user->assignRole('patient');

            return $user;
        });

        $patient->load('roles');

        return $this->successResponse(
            data: new UserResource($patient),
            message: 'Patient account created successfully.',
            statusCode: 201
        );
    }

    // Lift a self-booking restriction from a patient account (Admin only).
    public function unrestrict(User $patient): JsonResponse {
        if (! $patient->hasRole('patient')) {
            throw new BusinessRuleException('The specified user is not a patient.', 404);
        }

        if (! $patient->isRestricted()) {
            throw new BusinessRuleException('This patient account is not currently restricted.', 422);
        }

        $patient->update([
            'restricted_until' => null,
            'last_restriction_reset_at' => Carbon::now(),
        ]);

        return $this->successResponse(
            data: new UserResource($patient->fresh()),
            message: 'Patient booking restriction has been lifted successfully.'
        );
    }
}