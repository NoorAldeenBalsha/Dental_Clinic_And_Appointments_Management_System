<?php

namespace App\Http\Resources;

use App\Enums\AppointmentStatus;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AppointmentResource extends JsonResource
{
    // Transform the appointment model while hiding clinical records from unauthorized users.
    public function toArray(Request $request): array {
        $authUser = auth('api')->user();

        return [
            'id' => $this->id,
            'appointment_date' => $this->appointment_date?->toDateString(),
            'start_time' => Carbon::parse($this->start_time)->format('H:i'),
            'end_time' => Carbon::parse($this->end_time)->format('H:i'),
            'status' => $this->status?->value,
            'patient' => $this->whenLoaded('patient', fn () => [
                'id' => $this->patient->id,
                'full_name' => $this->patient->full_name,
                'phone' => $this->patient->phone,
                'age' => $this->patient->age,
                'gender' => $this->patient->gender?->value,
                'is_restricted' => $this->patient->isRestricted(),
            ]),
            'doctor' => $this->whenLoaded('doctor', fn () => [
                'id' => $this->doctor->id,
                'full_name' => $this->doctor->full_name,
                'slot_duration_minutes' => $this->doctor->doctorProfile?->slot_duration_minutes,
            ]),
            'specialty' => $this->whenLoaded('specialty', fn () => [
                'id' => $this->specialty->id,
                'name' => $this->specialty->name,
            ]),
            'booked_by' => $this->whenLoaded('bookedBy', fn () => [
                'id' => $this->bookedBy->id,
                'full_name' => $this->bookedBy->full_name,
            ]),
            'cancellation' => $this->when($this->status === AppointmentStatus::CANCELLED, fn () => [
                'cancelled_by' => $this->cancelled_by,
                'cancelled_at' => $this->cancelled_at?->toIso8601String(),
                'reason' => $this->cancellation_reason,
            ]),
            'arrived_at' => $this->arrived_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'medical_record' => $this->when(
                $this->relationLoaded('medicalRecord')
                    && $this->medicalRecord !== null
                    && $this->canViewMedicalRecord($authUser),
                fn () => new MedicalRecordResource($this->medicalRecord)
            ),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }

    // Receptionists are strictly blocked from viewing clinical diagnoses.
    private function canViewMedicalRecord(?User $user): bool {
        if (! $user || ! $user->can('medical-records.view')) { return false; }

        if ($user->hasRole('admin')) { return true; }

        if ($user->id === $this->doctor_id) {  return true; }

        if ($user->id === $this->patient_id && $this->status === AppointmentStatus::COMPLETED) { return true; }

        return false;
    }
}