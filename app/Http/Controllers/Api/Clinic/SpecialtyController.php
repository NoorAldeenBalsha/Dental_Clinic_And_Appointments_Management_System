<?php

namespace App\Http\Controllers\Api\Clinic;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Clinic\StoreSpecialtyRequest;
use App\Http\Requests\Clinic\UpdateSpecialtyRequest;
use App\Http\Resources\SpecialtyResource;
use App\Models\Specialty;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SpecialtyController extends Controller
{
    use ApiResponse;

    // Display all dental specialties with doctors count and optional search.
    public function index(Request $request): JsonResponse {
        $search = $request->query('search');

        $specialties = Specialty::query()
            ->withCount('doctors')
            ->when($search, fn ($query) => $query->where('name', 'like', "%{$search}%"))
            ->orderBy('id')
            ->get();

        return $this->successResponse(
            data: SpecialtyResource::collection($specialties),
            message: 'Specialties retrieved successfully.'
        );
    }

    //Display a single specialty.
    public function show(Specialty $specialty): JsonResponse {
        $specialty->loadCount('doctors');

        return $this->successResponse(
            data: new SpecialtyResource($specialty),
            message: 'Specialty retrieved successfully.'
        );
    }

    // Create a new specialty.
    public function store(StoreSpecialtyRequest $request): JsonResponse {
        $specialty = Specialty::create($request->validated());
        $specialty->loadCount('doctors');

        return $this->successResponse(
            data: new SpecialtyResource($specialty),
            message: 'Specialty created successfully.',
            statusCode: 201
        );
    }

    // Update an existing specialty.
    public function update(UpdateSpecialtyRequest $request, Specialty $specialty): JsonResponse {
        $specialty->update($request->validated());
        $specialty->loadCount('doctors');

        return $this->successResponse(
            data: new SpecialtyResource($specialty),
            message: 'Specialty updated successfully.'
        );
    }

    // Delete a specialty if it has no linked doctors or appointments.
    public function destroy(Specialty $specialty): JsonResponse {
        if ($specialty->doctors()->exists() || $specialty->appointments()->exists()) {
            throw new BusinessRuleException(
                'Cannot delete a specialty that is assigned to doctors or linked to appointments.',
                422
            );
        }

        $specialty->delete();

        return $this->successResponse(
            data: null,
            message: 'Specialty deleted successfully.'
        );
    }
}