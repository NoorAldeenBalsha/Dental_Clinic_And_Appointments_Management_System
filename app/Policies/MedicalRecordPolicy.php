<?php

namespace App\Policies;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\MedicalRecord;
use App\Models\User;

class MedicalRecordPolicy
{
    //Determine whether the user can view a medical record.
    public function view(User $user, MedicalRecord $medicalRecord): bool {
        if (! $user->can('medical-records.view')) {
            return false;
        }

        if ($user->hasRole('admin')) {
            return true;
        }

        $appointment = $medicalRecord->appointment;
        if (! $appointment) {
            return false;
        }

        if ($user->id === $appointment->doctor_id) {
            return true;
        }

        return $user->id === $appointment->patient_id
            && $appointment->status === AppointmentStatus::COMPLETED;
    }

    /**
     * Determine whether the user can create or update the medical record for an appointment.
     * Strictly limited to the assigned doctor of that appointment.
     */
    public function writeForAppointment(User $user, Appointment $appointment): bool {
        return $user->can('medical-records.write')
            && $user->hasRole('doctor')
            && $user->id === $appointment->doctor_id;
    }
}