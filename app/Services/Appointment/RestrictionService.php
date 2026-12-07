<?php

namespace App\Services\Appointment;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\User;
use Carbon\Carbon;

class RestrictionService
{
    private const NO_SHOW_THRESHOLD = 2;
    private const WINDOW_DAYS = 60;
    private const RESTRICTION_DAYS = 14;

    // Evaluate recent no-shows and automatically restrict the patient if threshold is reached.
    public function evaluateAndApply(User $patient): bool {
        $windowStart = Carbon::now()->subDays(self::WINDOW_DAYS);

        if ($patient->last_restriction_reset_at !== null && $patient->last_restriction_reset_at->gt($windowStart)) {
            $windowStart = $patient->last_restriction_reset_at;
        }

        $noShowCount = Appointment::query()
            ->where('patient_id', $patient->id)
            ->where('status', AppointmentStatus::NO_SHOW->value)
            ->where('appointment_date', '>=', $windowStart->toDateString())
            ->count();

        if ($noShowCount >= self::NO_SHOW_THRESHOLD && ! $patient->isRestricted()) {
            $patient->update([
                'restricted_until' => Carbon::now()->addDays(self::RESTRICTION_DAYS),
            ]);

            return true;
        }

        return false;
    }
}