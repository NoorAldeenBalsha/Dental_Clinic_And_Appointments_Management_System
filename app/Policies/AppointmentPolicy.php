<?php

namespace App\Policies;

use App\Models\Appointment;
use App\Models\User;

class AppointmentPolicy
{
    // Determine whether the user can view the specified appointment.
    public function view(User $user, Appointment $appointment): bool {
        if ($user->can('appointments.view-all')) {
            return true;
        }

        return $user->can('appointments.view-own')
            && ($user->id === $appointment->patient_id || $user->id === $appointment->doctor_id);
    }

    // Determine whether the user can cancel the specified appointment.
    public function cancel(User $user, Appointment $appointment): bool{
        if ($user->can('appointments.cancel-any')) {
            return true;
        }

        return $user->can('appointments.cancel-own')
            && $user->id === $appointment->patient_id;
    }

    // Determine whether the user can mark the appointment as no-show.
    public function markNoShow(User $user, Appointment $appointment): bool {
        if (! $user->can('appointments.mark-no-show')) {
            return false;
        }

        if ($user->hasRole('admin') || $user->hasRole('receptionist')) {
            return true;
        }

        return $user->id === $appointment->doctor_id;
    }
}