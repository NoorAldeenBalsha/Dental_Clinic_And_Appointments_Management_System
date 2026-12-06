<?php

namespace App\Services\Clinic;

use App\Exceptions\BusinessRuleException;
use App\Models\Appointment;
use App\Models\DoctorProfile;
use App\Models\DoctorSchedule;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class DoctorService
{
    // List doctors with eager-loaded profile, specialties, and active schedules.
    public function listDoctors(?int $specialtyId = null, ?int $dayOfWeek = null, ?string $search = null): Collection {
        return User::query()
            ->role('doctor', 'api')
            ->with([
                'doctorProfile',
                'specialties:id,name,description',
                'schedules' => fn ($q) => $q->active()->orderBy('day_of_week')->orderBy('start_time'),
            ])
            ->when($specialtyId !== null, fn ($query) => $query->whereHas(
                'specialties',
                fn ($q) => $q->where('specialties.id', $specialtyId)
            ))
            ->when($dayOfWeek !== null, fn ($query) => $query->whereHas(
                'schedules',
                fn ($q) => $q->active()->where('day_of_week', $dayOfWeek)
            ))
            ->when($search, function ($query) use ($search): void {
                $query->where(function ($q) use ($search): void {
                    $q->where('first_name', 'like', "%{$search}%")
                        ->orWhere('last_name', 'like', "%{$search}%");
                });
            })
            ->orderBy('id')
            ->get();
    }

    // Create a new doctor account, profile, specialties, and optional initial schedules.
    public function createDoctor(array $data): User {
        return DB::transaction(function () use ($data): User {
            $doctor = User::create([
                'first_name' => $data['first_name'],
                'last_name' => $data['last_name'],
                'email' => $data['email'],
                'phone' => $data['phone'],
                'age' => $data['age'],
                'gender' => $data['gender'],
                'password' => $data['password'],
            ]);

            $doctor->assignRole('doctor');

            DoctorProfile::create([
                'user_id' => $doctor->id,
                'slot_duration_minutes' => $data['slot_duration_minutes'],
                'bio' => $data['bio'] ?? null,
            ]);

            $doctor->specialties()->sync($data['specialty_ids']);

            if (! empty($data['schedules'])) {
                $this->replaceSchedules($doctor, $data['schedules']);
            }

            return $doctor->load(['doctorProfile', 'specialties', 'schedules']);
        });
    }

    // Update doctor user information and profile details.
    public function updateDoctor(User $doctor, array $data): User {
        $this->ensureIsDoctor($doctor);

        return DB::transaction(function () use ($doctor, $data): User {
            $userFields = array_intersect_key($data, array_flip([
                'first_name', 'last_name', 'email', 'phone', 'age', 'gender',
            ]));

            if (! empty($userFields)) {
                $doctor->update($userFields);
            }

            $profileFields = array_intersect_key($data, array_flip([
                'slot_duration_minutes', 'bio',
            ]));

            if (! empty($profileFields)) {
                $doctor->doctorProfile()->updateOrCreate(
                    ['user_id' => $doctor->id],
                    $profileFields
                );
            }

            return $doctor->load(['doctorProfile', 'specialties', 'schedules']);
        });
    }

    // Delete a doctor account if no active appointments exist.  
    public function deleteDoctor(User $doctor): void {
        $this->ensureIsDoctor($doctor);

        if ($doctor->doctorAppointments()->active()->exists()) {
            throw new BusinessRuleException(
                'Cannot delete a doctor who still has active upcoming appointments.',
                422
            );
        }

        $doctor->delete();
    }

    // Sync specialties assigned to a doctor.
    public function syncSpecialties(User $doctor, array $specialtyIds): User {
        $this->ensureIsDoctor($doctor);

        $doctor->specialties()->sync($specialtyIds);

        return $doctor->load(['doctorProfile', 'specialties', 'schedules']);
    }

    /* Replace a doctor's weekly schedules and detect any existing future active appointments
      that fall outside the new working hours (without auto-cancelling them).*/
    public function updateSchedules(User $doctor, array $schedules): array {
        $this->ensureIsDoctor($doctor);

        DB::transaction(function () use ($doctor, $schedules): void {
            $this->replaceSchedules($doctor, $schedules);
        });

        $doctor->load(['doctorProfile', 'specialties', 'schedules']);

        $conflicts = $this->findConflictingFutureAppointments($doctor);

        return [
            'doctor' => $doctor,
            'conflicting_appointments_count' => count($conflicts),
            'conflicting_appointments' => $conflicts,
        ];
    }

    private function replaceSchedules(User $doctor, array $schedules): void {
        $doctor->schedules()->delete();

        foreach ($schedules as $item) {
            DoctorSchedule::create([
                'doctor_id' => $doctor->id,
                'day_of_week' => $item['day_of_week'],
                'start_time' => Carbon::parse($item['start_time'])->format('H:i:s'),
                'end_time' => Carbon::parse($item['end_time'])->format('H:i:s'),
                'is_active' => $item['is_active'] ?? true,
            ]);
        }
    }

    // Find future active appointments for this doctor that no longer fit within active schedules.
    private function findConflictingFutureAppointments(User $doctor): array  {
        $today = Carbon::today()->toDateString();
        $activeSchedules = $doctor->schedules()->active()->get()->groupBy(fn ($s) => $s->day_of_week->value);

        $futureAppointments = Appointment::query()
            ->active()
            ->with('patient:id,first_name,last_name,phone')
            ->where('doctor_id', $doctor->id)
            ->whereDate('appointment_date', '>=', $today)
            ->get();

        $conflicts = [];

        foreach ($futureAppointments as $appointment) {
            $dateStr = $appointment->appointment_date->toDateString();
            $dayOfWeek = Carbon::parse($dateStr)->dayOfWeek;
            $apptStart = Carbon::parse("{$dateStr} {$appointment->start_time}");
            $apptEnd = Carbon::parse("{$dateStr} {$appointment->end_time}");

            $dayShifts = $activeSchedules->get($dayOfWeek, collect());

            $fitsAnyShift = $dayShifts->contains(function (DoctorSchedule $shift) use ($dateStr, $apptStart, $apptEnd): bool {
                $shiftStart = Carbon::parse("{$dateStr} {$shift->start_time}");
                $shiftEnd = Carbon::parse("{$dateStr} {$shift->end_time}");

                return $apptStart->gte($shiftStart) && $apptEnd->lte($shiftEnd);
            });

            if (! $fitsAnyShift) {
                $conflicts[] = [
                    'appointment_id' => $appointment->id,
                    'appointment_date' => $dateStr,
                    'start_time' => Carbon::parse($appointment->start_time)->format('H:i'),
                    'end_time' => Carbon::parse($appointment->end_time)->format('H:i'),
                    'patient' => [
                        'id' => $appointment->patient?->id,
                        'full_name' => $appointment->patient?->full_name,
                        'phone' => $appointment->patient?->phone,
                    ],
                ];
            }
        }

        return $conflicts;
    }

    public function ensureIsDoctor(User $user): void {
        if (! $user->hasRole('doctor')) { throw new BusinessRuleException('The specified user is not a doctor.', 404);}
    }
}