# System Design & Architecture — Dental Clinic & Appointments Management System API

## 1. Architectural Overview

The application is designed as a modular, stateless RESTful API built with **Laravel**, following a strict separation of concerns across five layers:

1. **Routing & Middleware Layer (`routes/api.php`, `bootstrap/app.php`):**
   - Groups endpoints under the `/api` prefix.
   - Separates public discovery endpoints (`/specialties`, `/doctors`, `/available-slots`) from protected endpoints guarded by `auth:api` (JWT) and Spatie `permission:*` middleware.
   - Forces JSON responses for all `/api/*` requests and prevents web login redirects (`401 Unauthenticated` instead of `500`).
2. **Validation Layer (`app/Http/Requests/`):**
   - Dedicated `FormRequest` classes validate payloads, query parameters, enum values, time formats, and non-overlapping schedule intervals before any business logic executes.
3. **Controller Layer (`app/Http/Controllers/Api/`):**
   - Thin controllers that authorize actions via Laravel Policies, delegate execution to the Service Layer, and format outputs through Eloquent API Resources.
4. **Service Layer (`app/Services/`):**
   - Encapsulates core domain rules, database transactions, pessimistic row locking (`lockForUpdate()`), slot slicing algorithms, state machine transitions, and automated patient restriction logic.
5. **Authorization & Presentation Layer (`app/Policies/`, `app/Http/Resources/`):**
   - Enforces object-level ownership (`AppointmentPolicy`, `MedicalRecordPolicy`) and conditional field visibility (e.g., hiding `medical_record` from receptionists).

---

## 2. Database Schema & Entity Relationships

### Core Tables

| Table | Primary Key | Key Columns & Constraints | Relationships |
| :--- | :--- | :--- | :--- |
| `users` | `id` | `first_name`, `last_name`, `email` (unique), `phone` (unique), `age`, `gender`, `password`, `restricted_until` (nullable timestamp) | Has one `DoctorProfile`; has many `DoctorSchedule`, `Appointment` (as patient, doctor, or creator), `MedicalRecord` |
| `doctor_profiles` | `id` | `user_id` (unique FK → `users.id`), `slot_duration_minutes` (`30` or `45`), `bio` | Belongs to `User` (`1:1`) |
| `specialties` | `id` | `name` (unique), `description` | Belongs to many `User` (doctors) via `doctor_specialty`; has many `Appointment` |
| `doctor_specialty` | `id` | `doctor_id` (FK → `users.id`), `specialty_id` (FK → `specialties.id`), unique composite `(doctor_id, specialty_id)` | Pivot table (`M:N`) between doctors and specialties |
| `doctor_schedules` | `id` | `doctor_id` (FK → `users.id`), `day_of_week` (`0` Sun – `6` Sat), `start_time`, `end_time`, `is_active` | Belongs to `User` (doctor, `1:N`) |
| `appointments` | `id` | `patient_id`, `doctor_id`, `specialty_id`, `booked_by` (FKs), `appointment_date`, `start_time`, `end_time`, `status`, `arrived_at`, `completed_at`, `cancelled_by`, `cancelled_at`, `cancellation_reason` | Belongs to `patient`, `doctor`, `specialty`, `bookedBy`; has one `MedicalRecord` |
| `medical_records` | `id` | `appointment_id` (unique FK → `appointments.id`), `doctor_id` (FK → `users.id`), `diagnosis`, `prescription`, `procedures`, `notes` | Belongs to `Appointment` (`1:1`) and `User` (doctor) |

### RBAC Tables (`spatie/laravel-permission`)
Configured on the `api` guard: `roles`, `permissions`, `model_has_roles`, `model_has_permissions`, and `role_has_permissions`.

---

## 3. Authentication & Access Control Matrix

### Stateless JWT Authentication
- Powered by `tymon/jwt-auth` on the `api` guard.
- Tokens are issued upon `/api/auth/register` and `/api/auth/login`, refreshed via `/api/auth/refresh`, and blacklisted on `/api/auth/logout`.

### Role & Policy Enforcement Matrix

| Resource / Action | Admin | Receptionist | Doctor | Patient |
| :--- | :--- | :--- | :--- | :--- |
| **Roles & Permissions CRUD** | Allowed (`admin` role protected) | Forbidden (`403`) | Forbidden (`403`) | Forbidden (`403`) |
| **Specialties & Doctors Write** | Allowed | Forbidden (`403`) | Forbidden (`403`) | Forbidden (`403`) |
| **Register Walk-in Patient** | Allowed | Allowed | Forbidden (`403`) | Forbidden (`403`) |
| **Unrestrict Restricted Patient** | Allowed | Forbidden (`403`) | Forbidden (`403`) | Forbidden (`403`) |
| **Book Appointment** | Any patient (bypasses ban) | Any patient (bypasses ban) | Forbidden (`403`) | Self only (blocked if restricted) |
| **View Appointments** | All clinic appointments | All (no `medical_record`) | Own schedule only | Own appointments only |
| **Cancel Appointment** | Anytime before completion | Anytime before completion | Forbidden (`403`) | Own only (`>= 6h` before start) |
| **Mark Arrived (`arrived`)** | Allowed | Allowed | Forbidden (`403`) | Forbidden (`403`) |
| **Mark No-Show (`no_show`)** | Allowed | Allowed | Own appointments only | Forbidden (`403`) |
| **View Medical Record** | Allowed | Forbidden (`403`) | Assigned doctor only | Own `completed` visit only |
| **Write / Update Medical Record** | Forbidden (`403`) | Forbidden (`403`) | Assigned doctor only (`Policy`) | Forbidden (`403`) |

---

## 4. Core Algorithms & Domain Workflows

### 1. Dynamic Available Slot Generation (`SlotGeneratorService`)
When `GET /api/doctors/{doctor}/available-slots?date=YYYY-MM-DD` is called:
1. Parses `date` and resolves `day_of_week` (`0` = Sunday through `6` = Saturday).
2. Queries active `DoctorSchedule` rows for that doctor and day of week.
3. Slices each working window `[start_time, end_time)` into fixed intervals matching `doctor_profile.slot_duration_minutes` (`30` or `45` minutes), discarding any trailing remainder shorter than the slot duration.
4. Queries existing non-cancelled, non-no-show appointments (`pending`, `confirmed`, `arrived`, `completed`) for that doctor on `date`.
5. Removes any generated slot that overlaps an existing booking (`slotStart < bookingEnd && slotEnd > bookingStart`), as well as slots already in the past if `date` is today.

### 2. Concurrency-Safe Booking (`AppointmentService`)
To eliminate double-booking race conditions under concurrent requests:
1. Opens a `DB::transaction()`.
2. Validates the requested `start_time` against the doctor's active schedule and slot duration via `SlotGeneratorService::resolveValidScheduleSlot()`.
3. Locks existing active appointments for the same `doctor_id` and `appointment_date` using `lockForUpdate()`.
4. Checks for time-interval overlap (`existing.start_time < newEnd && existing.end_time > newStart`); if found, aborts with `409 Conflict`.
5. Inserts the confirmed appointment (and creates the patient account atomically if `new_patient` was supplied by staff).

### 3. Appointment Lifecycle State Machine

| From Status | Trigger Endpoint | To Status | Rules & Side Effects |
| :--- | :--- | :--- | :--- |
| `pending` | `POST /appointments/{id}/confirm` | `confirmed` | Staff confirmation |
| `pending`, `confirmed` | `POST /appointments/{id}/cancel` | `cancelled` | Patients must cancel `>= 6 hours` before start; records `cancelled_by`, `cancelled_at`, `reason` |
| `confirmed` | `POST /appointments/{id}/arrive` | `arrived` | Records `arrived_at` timestamp at reception check-in |
| `confirmed` | `POST /appointments/{id}/no-show` | `no_show` | Allowed only after appointment start time; triggers 60-day no-show audit |
| `confirmed`, `arrived`, `completed` | `POST /appointments/{id}/medical-record` | `completed` | Assigned doctor only; upserts `MedicalRecord` and sets `completed_at` |

### 4. Automated No-Show Restriction Engine
1. Whenever an appointment is marked `no_show`, the service counts all `no_show` appointments for that `patient_id` within the rolling **60-day** window (`now()->subDays(60)` to `now()`).
2. If the count reaches **2 or more**, `users.restricted_until` is set to `now()->addDays(14)`.
3. While `restricted_until` is in the future, self-booking (`POST /appointments`) fails with `403 Forbidden`, whereas receptionist/admin bookings remain permitted and only an admin can manually clear the ban via `POST /patients/{patient}/unrestrict`.

### 5. Schedule Update Conflict Detection
When an admin updates a doctor's weekly schedule via `PUT /api/doctors/{doctor}/schedules`:
- Existing schedules are replaced inside a transaction.
- Future active appointments (`pending`, `confirmed`) for that doctor are evaluated against the updated weekly shifts.
- Any appointment whose day or time window is no longer covered is returned in `conflicting_appointments` alongside `conflicting_appointments_count` so reception can reschedule affected patients without data loss.

---

## 5. Standardized API Envelope & Error Handling

Global exception handlers registered in `bootstrap/app.php` catch validation, authentication, authorization, model-not-found, route-not-found, and domain exceptions, returning a uniform JSON envelope:

```json
{
  "success": false,
  "message": "Human-readable summary of the outcome or error.",
  "data": null,
  "errors": null
}
```

| HTTP Status | Meaning in API |
| :--- | :--- |
| `200 OK` | Successful read, update, deletion, or state transition |
| `201 Created` | Resource created (registration, role, specialty, doctor, booking, medical record) |
| `401 Unauthorized` | Missing, expired, or blacklisted JWT token |
| `403 Forbidden` | Missing Spatie permission, Policy denial, restricted patient self-booking, or protected `admin` role |
| `404 Not Found` | Unknown endpoint or non-existent model ID |
| `409 Conflict` | Concurrent or duplicate slot booking collision |
| `422 Unprocessable Content` | Input validation error or domain rule violation (e.g., `< 6h` cancellation, invalid state transition) |

---

## 6. Project Directory Structure

```text
├── app/
│   ├── Enums/                  # AppointmentStatus, DayOfWeek, Gender
│   ├── Exceptions/             # Domain-specific HTTP exceptions (403, 409, 422)
│   ├── Http/
│   │   ├── Controllers/Api/    # Auth, RBAC, and Clinic controllers
│   │   ├── Requests/           # FormRequest validation classes
│   │   └── Resources/          # Eloquent JSON API Resources
│   ├── Models/                 # User, DoctorProfile, Specialty, DoctorSchedule, Appointment, MedicalRecord
│   ├── Policies/               # AppointmentPolicy, MedicalRecordPolicy
│   └── Services/               # Auth, RBAC, SlotGenerator, Appointment, MedicalRecord services
├── bootstrap/app.php           # Middleware aliases, JSON API enforcement & exception mapping
├── database/
│   ├── migrations/             # Schema definitions & foreign key constraints
│   └── seeders/                # DatabaseSeeder, RBAC seeders & ClinicDemoSeeder
├── postman/                    # Exported Postman collection with saved response examples
├── routes/api.php              # Versionless RESTful API routes
├── DESIGN.md                   # System architecture & technical design documentation
└── README.md                   # Setup instructions, demo credentials & verification guide
```