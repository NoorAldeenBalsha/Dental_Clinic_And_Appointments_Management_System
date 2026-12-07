<?php

namespace App\Services\Appointment;

use App\Enums\AppointmentStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Appointment;
use App\Models\DoctorProfile;
use App\Models\User;
use App\Services\Clinic\SlotGeneratorService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AppointmentService
{
    private const PATIENT_CANCEL_MIN_HOURS = 6;

    public function __construct(
        private readonly SlotGeneratorService $slotGeneratorService,
        private readonly RestrictionService $restrictionService
    ) {}

    // List all clinic appointments (Admin & Receptionist) with optional filters.
    public function listAllAppointments(array $filters = []): Collection{
        $query = Appointment::query()
            ->with(['patient', 'doctor.doctorProfile', 'specialty', 'bookedBy', 'cancelledBy', 'medicalRecord']);

        return $this->applyFilters($query, $filters)
            ->orderByDesc('appointment_date')
            ->orderBy('start_time')
            ->get();
    }

    // List appointments scoped strictly to the authenticated Patient or Doctor.
    public function listOwnAppointments(User $actor, array $filters = []): Collection {
        $query = Appointment::query()
            ->with(['patient', 'doctor.doctorProfile', 'specialty', 'bookedBy', 'cancelledBy', 'medicalRecord']);

        if ($actor->hasRole('doctor')) {
            $query->where('doctor_id', $actor->id);
        } else {
            $query->where('patient_id', $actor->id);
        }

        return $this->applyFilters($query, $filters)
            ->orderByDesc('appointment_date')
            ->orderBy('start_time')
            ->get();
    }

    // Concurrency-safe appointment booking enforcing schedule, restriction, and double-booking rules.
    public function book(User $actor, array $data): Appointment {
        $canBookForAny = $actor->can('appointments.book-any');

        if (! $canBookForAny && (isset($data['patient_id']) || isset($data['new_patient']))) {
            throw new BusinessRuleException(
                'You are only authorized to book appointments for your own account.',
                403
            );
        }

        $doctor = User::with('doctorProfile')->find($data['doctor_id']);
        if (! $doctor || ! $doctor->hasRole('doctor') || ! $doctor->doctorProfile) {
            throw new BusinessRuleException('The selected user is not an active doctor.', 422);
        }

        // Verify specialty belongs to doctor
        $practicesSpecialty = $doctor->specialties()
            ->where('specialties.id', $data['specialty_id'])
            ->exists();

        if (! $practicesSpecialty) {
            throw new BusinessRuleException('The selected doctor does not practice this specialty.', 422);
        }

        // Verify slot falls within doctor's active schedule and is in the future
        $slot = $this->slotGeneratorService->resolveValidScheduleSlot(
            doctor: $doctor,
            date: $data['appointment_date'],
            startTime: $data['start_time']
        );

        return DB::transaction(function () use ($actor, $canBookForAny, $doctor, $data, $slot): Appointment {
            // Acquire pessimistic row-level lock on doctor profile to prevent simultaneous double-booking
            DoctorProfile::query()
                ->where('user_id', $doctor->id)
                ->lockForUpdate()
                ->first();

            // Resolve target patient (self, existing patient, or inline new patient registration)
            $patient = $this->resolveTargetPatient($actor, $canBookForAny, $data);

            // Lock patient row to prevent concurrent overlapping bookings by the same patient
            $lockedPatient = User::query()
                ->where('id', $patient->id)
                ->lockForUpdate()
                ->firstOrFail();

            // Enforce self-booking restriction for patients (Receptionist & Admin bypass)
            if (! $canBookForAny && $lockedPatient->isRestricted()) {
                $until = $lockedPatient->restricted_until->format('Y-m-d H:i');
                throw new BusinessRuleException(
                    "Your account is temporarily restricted from self-booking until {$until}. Please contact reception.",
                    403
                );
            }

            // Check doctor slot conflict (409 Conflict)
            $doctorConflict = Appointment::query()
                ->active()
                ->where('doctor_id', $doctor->id)
                ->whereDate('appointment_date', $data['appointment_date'])
                ->where('start_time', '<', $slot['end_time'])
                ->where('end_time', '>', $slot['start_time'])
                ->exists();

            if ($doctorConflict) {
                throw new BusinessRuleException(
                    'This time slot has already been booked for the selected doctor.',
                    409
                );
            }

            // Check patient overlapping appointment conflict (409 Conflict)
            $patientConflict = Appointment::query()
                ->active()
                ->where('patient_id', $lockedPatient->id)
                ->whereDate('appointment_date', $data['appointment_date'])
                ->where('start_time', '<', $slot['end_time'])
                ->where('end_time', '>', $slot['start_time'])
                ->exists();

            if ($patientConflict) {
                throw new BusinessRuleException(
                    'You already have another appointment scheduled during this time slot.',
                    409
                );
            }

            $appointment = Appointment::create([
                'patient_id' => $lockedPatient->id,
                'doctor_id' => $doctor->id,
                'specialty_id' => $data['specialty_id'],
                'booked_by' => $actor->id,
                'appointment_date' => $data['appointment_date'],
                'start_time' => $slot['start_time'],
                'end_time' => $slot['end_time'],
                'status' => AppointmentStatus::CONFIRMED,
            ]);

            return $appointment->load(['patient', 'doctor.doctorProfile', 'specialty', 'bookedBy']);
        });
    }

    // Cancel an appointment enforcing the 6-hour rule for patients and locking completed visits.
    public function cancel(User $actor, Appointment $appointment, ?string $reason = null): Appointment {
        if ($appointment->status->isTerminal()) {
            throw new BusinessRuleException(
                "Cannot modify or cancel an appointment that is already {$appointment->status->value}.",
                422
            );
        }

        $canCancelAny = $actor->can('appointments.cancel-any');

        if (! $canCancelAny) {
            $appointmentStart = Carbon::parse("{$appointment->appointment_date->toDateString()} {$appointment->start_time}");
            $minutesUntilStart = Carbon::now()->diffInMinutes($appointmentStart, false);

            if ($minutesUntilStart < self::PATIENT_CANCEL_MIN_HOURS * 60) {
                throw new BusinessRuleException(
                    'Appointments can only be cancelled at least 6 hours in advance. Please contact reception.',
                    422
                );
            }
        }

        $appointment->update([
            'status' => AppointmentStatus::CANCELLED,
            'cancelled_by' => $actor->id,
            'cancelled_at' => Carbon::now(),
            'cancellation_reason' => $reason,
        ]);

        return $appointment->load(['patient', 'doctor.doctorProfile', 'specialty', 'bookedBy', 'cancelledBy']);
    }

    // Confirm a pending appointment (Receptionist & Admin).
    public function confirm(Appointment $appointment): Appointment {
        if ($appointment->status !== AppointmentStatus::PENDING) {
            throw new BusinessRuleException(
                "Only pending appointments can be confirmed. Current status: {$appointment->status->value}.",
                422
            );
        }

        $appointment->update([
            'status' => AppointmentStatus::CONFIRMED,
        ]);

        return $appointment->load(['patient', 'doctor.doctorProfile', 'specialty', 'bookedBy']);
    }

    // Mark patient arrival at the clinic (Receptionist & Admin).
    public function markArrived(Appointment $appointment): Appointment {
        if (! in_array($appointment->status, [AppointmentStatus::PENDING, AppointmentStatus::CONFIRMED], true)) {
            throw new BusinessRuleException(
                "Cannot mark arrival for an appointment with status {$appointment->status->value}.",
                422
            );
        }

        $appointment->update([
            'status' => AppointmentStatus::ARRIVED,
            'arrived_at' => Carbon::now(),
        ]);

        return $appointment->load(['patient', 'doctor.doctorProfile', 'specialty', 'bookedBy']);
    }

    // Mark an appointment as no-show and evaluate automatic 2-in-60-days patient restriction.
    public function markNoShow(Appointment $appointment): array {
        if (! in_array($appointment->status, [AppointmentStatus::PENDING, AppointmentStatus::CONFIRMED], true)) {
            throw new BusinessRuleException(
                "Cannot mark an appointment as no-show when its status is {$appointment->status->value}.",
                422
            );
        }

        $appointmentStart = Carbon::parse("{$appointment->appointment_date->toDateString()} {$appointment->start_time}");
        if ($appointmentStart->isFuture()) {
            throw new BusinessRuleException(
                'Cannot mark an appointment as no-show before its scheduled start time.',
                422
            );
        }

        return DB::transaction(function () use ($appointment): array {
            $appointment->update([
                'status' => AppointmentStatus::NO_SHOW,
            ]);

            $patient = User::query()->where('id', $appointment->patient_id)->lockForUpdate()->firstOrFail();
            $restrictionApplied = $this->restrictionService->evaluateAndApply($patient);

            $appointment->load(['patient', 'doctor.doctorProfile', 'specialty', 'bookedBy']);

            return [
                'appointment' => $appointment,
                'restriction_applied' => $restrictionApplied,
            ];
        });
    }

    // Resolve target patient inside booking transaction.
    private function resolveTargetPatient(User $actor, bool $canBookForAny, array $data): User {
        if (! $canBookForAny) {
            return $actor;
        }

        if (! empty($data['new_patient'])) {
            $patientData = $data['new_patient'];
            $newPatient = User::create([
                'first_name' => $patientData['first_name'],
                'last_name' => $patientData['last_name'],
                'email' => $patientData['email'],
                'phone' => $patientData['phone'],
                'age' => $patientData['age'],
                'gender' => $patientData['gender'],
                'password' => $patientData['password'] ?? Str::random(12),
            ]);
            $newPatient->assignRole('patient');

            return $newPatient;
        }

        if (empty($data['patient_id'])) {
            throw new BusinessRuleException(
                'Either patient_id or new_patient details must be provided when booking on behalf of a patient.',
                422
            );
        }

        $patient = User::find($data['patient_id']);
        if (! $patient || ! $patient->hasRole('patient')) {
            throw new BusinessRuleException('The specified user is not a registered patient.', 422);
        }

        return $patient;
    }

    // Apply status, date, timeframe, doctor, patient, and specialty filters.
    private function applyFilters(Builder $query, array $filters): Builder {
        $today = Carbon::today()->toDateString();

        return $query
            ->when(! empty($filters['status']), fn ($q) => $q->where('status', $filters['status']))
            ->when(! empty($filters['doctor_id']), fn ($q) => $q->where('doctor_id', (int) $filters['doctor_id']))
            ->when(! empty($filters['patient_id']), fn ($q) => $q->where('patient_id', (int) $filters['patient_id']))
            ->when(! empty($filters['specialty_id']), fn ($q) => $q->where('specialty_id', (int) $filters['specialty_id']))
            ->when(! empty($filters['date']), fn ($q) => $q->whereDate('appointment_date', $filters['date']))
            ->when(($filters['timeframe'] ?? null) === 'upcoming', fn ($q) => $q->whereDate('appointment_date', '>=', $today))
            ->when(($filters['timeframe'] ?? null) === 'past', fn ($q) => $q->whereDate('appointment_date', '<', $today));
    }
}