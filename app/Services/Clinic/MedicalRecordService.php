<?php

namespace App\Services\Clinic;

use App\Enums\AppointmentStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Appointment;
use App\Models\MedicalRecord;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class MedicalRecordService
{
    // Create or update the medical record for an appointment and transition it to completed.
    public function upsertForAppointment(User $doctor, Appointment $appointment, array $data): Appointment {
        if (in_array($appointment->status, [AppointmentStatus::CANCELLED, AppointmentStatus::NO_SHOW], true)) {
            throw new BusinessRuleException(
                "Cannot write a medical record for an appointment with status {$appointment->status->value}.",
                422
            );
        }

        if ($appointment->status !== AppointmentStatus::COMPLETED && $appointment->appointment_date->isFuture()) {
            throw new BusinessRuleException(
                'Cannot complete or document a medical record for a future appointment.',
                422
            );
        }

        return DB::transaction(function () use ($doctor, $appointment, $data): Appointment {
            MedicalRecord::updateOrCreate(
                ['appointment_id' => $appointment->id],
                [
                    'doctor_id' => $doctor->id,
                    'diagnosis' => $data['diagnosis'],
                    'prescription' => $data['prescription'] ?? null,
                    'procedures' => $data['procedures'] ?? null,
                    'notes' => $data['notes'] ?? null,
                ]
            );

            if ($appointment->status !== AppointmentStatus::COMPLETED) {
                $now = Carbon::now();

                $appointment->update([
                    'status' => AppointmentStatus::COMPLETED,
                    'arrived_at' => $appointment->arrived_at ?? $now,
                    'completed_at' => $now,
                ]);
            }

            return $appointment->load([
                'patient',
                'doctor.doctorProfile',
                'specialty',
                'bookedBy',
                'medicalRecord',
            ]);
        });
    }
}