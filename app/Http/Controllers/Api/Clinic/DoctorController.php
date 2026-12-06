<?php

namespace App\Http\Controllers\Api\Clinic;

use App\Http\Controllers\Controller;
use App\Http\Requests\Clinic\AvailableSlotsRequest;
use App\Http\Requests\Clinic\StoreDoctorRequest;
use App\Http\Requests\Clinic\SyncDoctorSpecialtiesRequest;
use App\Http\Requests\Clinic\UpdateDoctorRequest;
use App\Http\Requests\Clinic\UpdateDoctorSchedulesRequest;
use App\Http\Resources\DoctorResource;
use App\Models\User;
use App\Services\Clinic\DoctorService;
use App\Services\Clinic\SlotGeneratorService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DoctorController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly DoctorService $doctorService,
        private readonly SlotGeneratorService $slotGeneratorService
    ) {}

    // Display doctors filtered by specialty_id, day_of_week, or search name.
    public function index(Request $request): JsonResponse {
        $specialtyId = $request->filled('specialty_id') ? (int) $request->query('specialty_id') : null;
        $dayOfWeek = $request->filled('day_of_week') ? (int) $request->query('day_of_week') : null;

        $doctors = $this->doctorService->listDoctors(
            specialtyId: $specialtyId,
            dayOfWeek: $dayOfWeek,
            search: $request->query('search')
        );

        return $this->successResponse(
            data: DoctorResource::collection($doctors),
            message: 'Doctors retrieved successfully.'
        );
    }

    //* Display a specific doctor with profile, specialties, and weekly schedules.
    public function show(User $doctor): JsonResponse {
        $this->doctorService->ensureIsDoctor($doctor);

        $doctor->load([
            'doctorProfile',
            'specialties:id,name,description',
            'schedules' => fn ($q) => $q->orderBy('day_of_week')->orderBy('start_time'),
        ]);

        return $this->successResponse(
            data: new DoctorResource($doctor),
            message: 'Doctor profile retrieved successfully.'
        );
    }

    // Return available appointment time slots for a doctor on a specific date.
    public function availableSlots(AvailableSlotsRequest $request, User $doctor): JsonResponse {
        $date = $request->validated('date');
        $slots = $this->slotGeneratorService->getAvailableSlots($doctor, $date);

        return $this->successResponse(
            data: [
                'doctor_id' => $doctor->id,
                'doctor_name' => $doctor->full_name,
                'date' => $date,
                'slot_duration_minutes' => $doctor->doctorProfile?->slot_duration_minutes,
                'available_slots_count' => count($slots),
                'available_slots' => $slots,
            ],
            message: 'Available time slots retrieved successfully.'
        );
    }

    // Create a new doctor account, profile, specialties, and optional schedules.
    public function store(StoreDoctorRequest $request): JsonResponse {
        $doctor = $this->doctorService->createDoctor($request->validated());

        return $this->successResponse(
            data: new DoctorResource($doctor),
            message: 'Doctor created successfully.',
            statusCode: 201
        );
    }

    // Update an existing doctor's profile and details.
    public function update(UpdateDoctorRequest $request, User $doctor): JsonResponse {
        $updatedDoctor = $this->doctorService->updateDoctor($doctor, $request->validated());

        return $this->successResponse(
            data: new DoctorResource($updatedDoctor),
            message: 'Doctor updated successfully.'
        );
    }

    // Delete a doctor account.
    public function destroy(User $doctor): JsonResponse {
        $this->doctorService->deleteDoctor($doctor);

        return $this->successResponse(
            data: null,
            message: 'Doctor deleted successfully.'
        );
    }

    // Sync specialties assigned to a doctor.
    public function syncSpecialties(SyncDoctorSpecialtiesRequest $request, User $doctor): JsonResponse {
        $updatedDoctor = $this->doctorService->syncSpecialties(
            doctor: $doctor,
            specialtyIds: $request->validated('specialty_ids')
        );

        return $this->successResponse(
            data: new DoctorResource($updatedDoctor),
            message: 'Doctor specialties updated successfully.'
        );
    }

    // Update a doctor's weekly schedule and return any conflicting future bookings.
    public function updateSchedules(UpdateDoctorSchedulesRequest $request, User $doctor): JsonResponse {
        $result = $this->doctorService->updateSchedules(
            doctor: $doctor,
            schedules: $request->validated('schedules')
        );

        return $this->successResponse(
            data: [
                'doctor' => new DoctorResource($result['doctor']),
                'conflicting_appointments_count' => $result['conflicting_appointments_count'],
                'conflicting_appointments' => $result['conflicting_appointments'],
            ],
            message: 'Doctor weekly schedule updated successfully.'
        );
    }
}