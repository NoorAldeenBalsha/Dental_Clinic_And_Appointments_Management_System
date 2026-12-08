<?php

namespace App\Http\Controllers\Api\Clinic;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Clinic\UpsertMedicalRecordRequest;
use App\Http\Resources\AppointmentResource;
use App\Http\Resources\MedicalRecordResource;
use App\Models\Appointment;
use App\Models\MedicalRecord;
use App\Models\User;
use App\Services\Clinic\MedicalRecordService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;

class MedicalRecordController extends Controller
{
    use AuthorizesRequests;

    public function __construct(
        private readonly MedicalRecordService $medicalRecordService
    ) {}

    // Retrieve the medical record linked to a specific appointment.
    public function show(Appointment $appointment): JsonResponse {
        $medicalRecord = $appointment->medicalRecord;

        if (! $medicalRecord) {
            throw new BusinessRuleException('No medical record has been created for this appointment yet.', 404);
        }

        $this->authorize('view', $medicalRecord);

        return self::success(
            data: new MedicalRecordResource($medicalRecord),
            message: 'Medical record retrieved successfully.'
        );
    }

    // Create or update the medical record for an appointment (assigned doctor only).
    public function upsert(UpsertMedicalRecordRequest $request, Appointment $appointment): JsonResponse {
        $this->authorize('writeForAppointment', [MedicalRecord::class, $appointment]);

        /** @var User $doctor */
        $doctor = auth('api')->user();
        $isNew = ! $appointment->medicalRecord()->exists();

        $updatedAppointment = $this->medicalRecordService->upsertForAppointment(
            doctor: $doctor,
            appointment: $appointment,
            data: $request->validated()
        );

        return self::success(
            data: new AppointmentResource($updatedAppointment),
            message: $isNew
                ? 'Medical record saved and appointment marked as completed.'
                : 'Medical record updated successfully.',
            statusCode: $isNew ? 201 : 200
        );
    }
}