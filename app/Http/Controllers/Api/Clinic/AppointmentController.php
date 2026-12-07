<?php

namespace App\Http\Controllers\Api\Clinic;

use App\Http\Controllers\Controller;
use App\Http\Requests\Appointment\BookAppointmentRequest;
use App\Http\Requests\Appointment\CancelAppointmentRequest;
use App\Http\Resources\AppointmentResource;
use App\Models\Appointment;
use App\Models\User;
use App\Services\Appointment\AppointmentService;
use App\Traits\ApiResponse;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AppointmentController extends Controller
{
    use ApiResponse, AuthorizesRequests;

    public function __construct(
        private readonly AppointmentService $appointmentService
    ) {}

    // List all clinic appointments with filtering (Admin & Receptionist).
    public function index(Request $request): JsonResponse{
        $appointments = $this->appointmentService->listAllAppointments(
            $request->only(['status', 'doctor_id', 'patient_id', 'specialty_id', 'date', 'timeframe'])
        );

        return $this->successResponse(
            data: AppointmentResource::collection($appointments),
            message: 'Appointments retrieved successfully.'
        );
    }

    // List appointments belonging to the authenticated Patient or Doctor.
    public function myAppointments(Request $request): JsonResponse {
        $user = auth('api')->user();

        $appointments = $this->appointmentService->listOwnAppointments(
            actor: $user,
            filters: $request->only(['status', 'specialty_id', 'date', 'timeframe'])
        );

        return $this->successResponse(
            data: AppointmentResource::collection($appointments),
            message: 'Your appointments retrieved successfully.'
        );
    }

    // Show a single appointment (protected by AppointmentPolicy).
    public function show(Appointment $appointment): JsonResponse {
        $this->authorize('view', $appointment);

        $appointment->load(['patient', 'doctor.doctorProfile', 'specialty', 'bookedBy', 'cancelledBy', 'medicalRecord']);

        return $this->successResponse(
            data: new AppointmentResource($appointment),
            message: 'Appointment details retrieved successfully.'
        );
    }

    // Book a new appointment (Patient for self, or Receptionist/Admin for any patient).
    public function store(BookAppointmentRequest $request): JsonResponse {
        $user = auth('api')->user();

        $appointment = $this->appointmentService->book(
            actor: $user,
            data: $request->validated()
        );

        return $this->successResponse(
            data: new AppointmentResource($appointment),
            message: 'Appointment booked successfully.',
            statusCode: 201
        );
    }

    //Cancel an appointment (Patient >= 6h before start, or Receptionist/Admin anytime before completion).
    public function cancel(CancelAppointmentRequest $request, Appointment $appointment): JsonResponse {
        $this->authorize('cancel', $appointment);

        $user = auth('api')->user();

        $cancelledAppointment = $this->appointmentService->cancel(
            actor: $user,
            appointment: $appointment,
            reason: $request->validated('reason')
        );

        return $this->successResponse(
            data: new AppointmentResource($cancelledAppointment),
            message: 'Appointment cancelled successfully.'
        );
    }

    // Confirm a pending appointment (Receptionist & Admin).
    public function confirm(Appointment $appointment): JsonResponse {
        $confirmedAppointment = $this->appointmentService->confirm($appointment);

        return $this->successResponse(
            data: new AppointmentResource($confirmedAppointment),
            message: 'Appointment confirmed successfully.'
        );
    }

    // Mark patient arrival at the clinic (Receptionist & Admin).
    public function markArrived(Appointment $appointment): JsonResponse {
        $arrivedAppointment = $this->appointmentService->markArrived($appointment);

        return $this->successResponse(
            data: new AppointmentResource($arrivedAppointment),
            message: 'Patient arrival recorded successfully.'
        );
    }

    // Mark patient as no-show and trigger automatic 60-day restriction evaluation.
    public function markNoShow(Appointment $appointment): JsonResponse {
        $this->authorize('markNoShow', $appointment);

        $result = $this->appointmentService->markNoShow($appointment);

        $message = $result['restriction_applied']
            ? 'Appointment marked as no-show. Patient has accumulated 2 no-shows within 60 days and is now restricted for 14 days.'
            : 'Appointment marked as no-show.';

        return $this->successResponse(
            data: [
                'appointment' => new AppointmentResource($result['appointment']),
                'restriction_applied' => $result['restriction_applied'],
            ],
            message: $message
        );
    }
}