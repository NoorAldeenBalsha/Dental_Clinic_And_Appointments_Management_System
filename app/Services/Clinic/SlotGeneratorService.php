<?php

namespace App\Services\Clinic;

use App\Exceptions\BusinessRuleException;
use App\Models\Appointment;
use App\Models\User;
use Carbon\Carbon;

class SlotGeneratorService
{
    // Generate all genuinely available time slots for a doctor on a given date (YYYY-MM-DD).
    public function getAvailableSlots(User $doctor, string $date): array {
        if (! $doctor->hasRole('doctor') || ! $doctor->doctorProfile) {
            throw new BusinessRuleException('The specified user is not an active doctor.', 404);
        }

        $targetDate = Carbon::createFromFormat('Y-m-d', $date)->startOfDay();
        $now = Carbon::now();

        if ($targetDate->lt($now->copy()->startOfDay())) { return []; }

        $slotDuration = $doctor->doctorProfile->slot_duration_minutes;
        $dayOfWeek = $targetDate->dayOfWeek; // 0 (Sunday) .. 6 (Saturday)

        $schedules = $doctor->schedules()
            ->active()
            ->where('day_of_week', $dayOfWeek)
            ->orderBy('start_time')
            ->get();

        if ($schedules->isEmpty()) { return [];}

        // Fetch active appointments for this doctor on the requested date
        $bookedAppointments = Appointment::query()
            ->active()
            ->where('doctor_id', $doctor->id)
            ->whereDate('appointment_date', $targetDate->toDateString())
            ->get(['start_time', 'end_time']);

        $availableSlots = [];

        foreach ($schedules as $schedule) {
            $shiftStart = Carbon::parse("{$targetDate->toDateString()} {$schedule->start_time}");
            $shiftEnd = Carbon::parse("{$targetDate->toDateString()} {$schedule->end_time}");

            $cursor = $shiftStart->copy();

            while ($cursor->copy()->addMinutes($slotDuration)->lte($shiftEnd)) {
                $slotStart = $cursor->copy();
                $slotEnd = $cursor->copy()->addMinutes($slotDuration);
                $cursor->addMinutes($slotDuration);

                // Skip slots that have already started/passed today
                if ($slotStart->lte($now)) { continue; }

                // Check overlap against existing active appointments
                $isBooked = $bookedAppointments->contains(function (Appointment $appointment) use ($targetDate, $slotStart, $slotEnd): bool {
                    $bookedStart = Carbon::parse("{$targetDate->toDateString()} {$appointment->start_time}");
                    $bookedEnd = Carbon::parse("{$targetDate->toDateString()} {$appointment->end_time}");

                    return $slotStart->lt($bookedEnd) && $slotEnd->gt($bookedStart);
                });

                if (! $isBooked) {
                    $availableSlots[] = [
                        'start_time' => $slotStart->format('H:i'),
                        'end_time' => $slotEnd->format('H:i'),
                        'duration_minutes' => $slotDuration,
                    ];
                }
            }
        }

        return $availableSlots;
    }

    // Verify that a requested start_time aligns with the doctor's schedule grid and return normalized start_time and end_time (H:i:s).
    public function resolveValidScheduleSlot(User $doctor, string $date, string $startTime): array {
        if (! $doctor->doctorProfile) {
            throw new BusinessRuleException('The selected user does not have a doctor profile.', 422);
        }

        $targetDate = Carbon::createFromFormat('Y-m-d', $date)->startOfDay();
        $normalizedStart = Carbon::parse($startTime)->format('H:i');
        $requestedStart = Carbon::parse("{$targetDate->toDateString()} {$normalizedStart}");

        if ($requestedStart->lte(Carbon::now())) {
            throw new BusinessRuleException('Appointments cannot be booked in the past.', 422);
        }

        $slotDuration = $doctor->doctorProfile->slot_duration_minutes;
        $requestedEnd = $requestedStart->copy()->addMinutes($slotDuration);

        $schedules = $doctor->schedules()
            ->active()
            ->where('day_of_week', $targetDate->dayOfWeek)
            ->get();

        foreach ($schedules as $schedule) {
            $shiftStart = Carbon::parse("{$targetDate->toDateString()} {$schedule->start_time}");
            $shiftEnd = Carbon::parse("{$targetDate->toDateString()} {$schedule->end_time}");

            if ($requestedStart->gte($shiftStart) && $requestedEnd->lte($shiftEnd)) {
                $minutesFromShiftStart = $shiftStart->diffInMinutes($requestedStart);
                if ($minutesFromShiftStart % $slotDuration === 0) {
                    return [
                        'start_time' => $requestedStart->format('H:i:s'),
                        'end_time' => $requestedEnd->format('H:i:s'),
                    ];
                }
            }
        }

        throw new BusinessRuleException( "The requested time slot is outside the doctor's working schedule or invalid.", 422);
    }
}