# System Analysis — Dental Clinic & Appointments Management System

## 1. Client Overview, Problem Statement & Legacy Vulnerability Fixes

### Client & Problem Statement
The client is the director of a multi-specialty dental clinic complex (**Orthodontics**, **Oral & Maxillofacial Surgery**, **Dental Implants**, **Endodontics**, and **Cosmetic Dentistry**) managing doctors with fixed weekly schedules, reception staff, and patients. Their legacy workflow suffered from appointment scheduling conflicts, repeated patient no-shows disrupting doctors' calendars, rigid hardcoded roles that prevented adding new staff roles, and critical security vulnerabilities caused by relying on frontend UI button hiding instead of server-side authorization.

### Solutions to Legacy System Flaws
1. **Patient Manually Modifying a Doctor's Medical Record via Direct HTTP Request:**
   - **Root Cause:** Relying solely on hiding buttons in the mobile application without enforcing backend permissions or ownership checks.
   - **Solution:** Enforce two-layer server-side protection on every medical record endpoint: **Spatie Permission middleware** (immediately rejecting patients and receptionists with `403 Forbidden`) combined with an Eloquent **Policy (`MedicalRecordPolicy`)** verifying that the authenticated doctor is the assigned doctor of that appointment (`$user->id === $appointment->doctor_id`). Additionally, **API Resources** conditionally exclude `medical_record` from JSON responses for unauthorized roles (such as receptionists).
2. **Simultaneous Double-Booking for the Same Doctor & Time Slot (Race Condition):**
   - **Root Cause:** Non-atomic check-then-insert queries allowing two concurrent requests to pass availability checks at the exact same moment.
   - **Solution:** Wrap booking creation inside a **`DB::transaction()`** using pessimistic row-level locking (**`lockForUpdate()`**) on the target doctor's `doctor_profiles` row before checking slot conflicts and inserting the appointment, returning **`409 Conflict`** to the second request.
3. **Inconsistent API Responses & Framework HTML Leaks:**
   - **Solution:** Centralize exception handling in `bootstrap/app.php` alongside three `public static` response helpers (`success()`, `error()`, and `pagination()`) defined on the base `App\Http\Controllers\Controller` class. Controllers invoke `self::success()` / `self::pagination()`, while global exception renderers invoke `Controller::error()`, guaranteeing that every response (`200`, `201`, `401`, `403`, `404`, `405`, `409`, `422`, `500`) follows the exact same JSON envelope without leaking HTML pages or stack traces.

=======================================================================================================================================================================

## 2. Complete Roles & Permissions Matrix

**Note on Guest (Unauthenticated User):** Can only access public catalog endpoints (`GET /api/specialties`, `GET /api/doctors`, `GET /api/doctors/{id}/available-slots`), self-register as a patient (`POST /api/auth/register`), and log in (`POST /api/auth/login`).
_______________________________________________________________________________________________________________________________________________________________________
   Operation / Action   |       Permission Key        |            Admin         |      Receptionist         |          Doctor           |           Patient           |
------------------------|-----------------------------|--------------------------|---------------------------|---------------------------|-----------------------------|
Self-register / Login   |           `(Public) `       |           Allowed        |          Allowed          |          Allowed          |          Allowed            |
------------------------|-----------------------------|--------------------------|---------------------------|---------------------------|-----------------------------|
View own profile, roles |      `(Authenticated)`      |           Allowed        |          Allowed          |          Allowed          |          Allowed            |
& permissions / Logout  |                             |                          |                           |                           |                             |
------------------------|-----------------------------|--------------------------|---------------------------|---------------------------|-----------------------------|
View roles & permissions|       `roles.view`,         |           Allowed        |         Denied            |         Denied            |         Denied              |
(with search & filter)  |       `permissions.view`    |                          |                           |                           |                             |
------------------------|-----------------------------|--------------------------|---------------------------|---------------------------|-----------------------------|
    Create / Update /   |        `roles.manage`       | Allowed (Primary `admin` |         Denied            |         Denied            |         Denied              |
 Delete dynamic roles   |                             |     role protected)      |                           |                           |                             |
------------------------|-----------------------------|--------------------------|---------------------------|---------------------------|-----------------------------|
 Grant / Revoke / Sync  |        `roles.manage`       | Allowed (Cannot strip    |         Denied            |         Denied            |         Denied              |
 permissions on a role  |                             |     `admin` role)        |                           |                           |                             |
------------------------|-----------------------------|--------------------------|---------------------------|---------------------------|-----------------------------|
 Assign role to a user  |     `users.assign-role`     | Allowed (Primary Admin   |         Denied            |         Denied            |         Denied              |
                        |                             |   account protected)     |                           |                           |                             |
------------------------|-----------------------------|--------------------------|---------------------------|---------------------------|-----------------------------|
  View specialties &    | `(Public / Authenticated)`  |           Allowed        |          Allowed          |          Allowed          |          Allowed            |
doctors (with filtering)|                             |                          |                           |                           |                             |
------------------------|-----------------------------|--------------------------|---------------------------|---------------------------|-----------------------------|
   Manage specialties   |    `specialties.manage`     |           Allowed        |         Denied            |         Denied            |         Denied              |
 (Create/Update/Delete) |                             |                          |                           |                           |                             |
------------------------|-----------------------------|--------------------------|---------------------------|---------------------------|-----------------------------|
Manage doctors, link    |      `doctors.manage`       |           Allowed        |         Denied            |         Denied            |         Denied              |
specialties & weekly    |                             |                          |                           |                           |                             |
    schedules           |                             |                          |                           |                           |                             |
------------------------|-----------------------------|--------------------------|---------------------------|---------------------------|-----------------------------|
Create patient account  |      `patients.create`      |           Allowed        |          Allowed          |          Denied           |       Denied (Uses public   |
on behalf of walk-in    |                             |                          |                           |                           |        `/auth/register`)    |
        patient         |                             |                          |                           |                           |                             |
------------------------|-----------------------------|--------------------------|---------------------------|---------------------------|-----------------------------|
Lift booking restriction|    `patients.unrestrict`    |           Allowed        |         Denied            |         Denied            |         Denied              |
    from a restricted   |                             |                          |                           |                           |                             |
    patient             |                             |                          |                           |                           |                             |
------------------------|-----------------------------|--------------------------|---------------------------|---------------------------|-----------------------------|
View doctor available   |  `(Public / Authenticated)` |           Allowed        |          Allowed          |          Allowed          |          Allowed            |
    time slots for a    |                             |                          |                           |                           |                             |
    specific date       |                             |                          |                           |                           |                             |
------------------------|-----------------------------|--------------------------|---------------------------|---------------------------|-----------------------------|
Book appointment for    |  `appointments.book-self`   | Denied (Uses `book-any`) |  Denied (Uses `book-any`) |           Denied          | Allowed (If not restricted, |
        self            |                             |                          |                           |                           |no clash, valid future slot) |
------------------------|-----------------------------|--------------------------|---------------------------|---------------------------|-----------------------------|
   Book appointment for |    `appointments.book-any`  |     Allowed (Bypasses    | Allowed (Bypasses patient |           Denied          |           Denied            |
        any patient     |                             |     patient restriction) |            restriction)   |                           |                             |
------------------------|-----------------------------|--------------------------|---------------------------|---------------------------|-----------------------------|
 View own appointments  |   `appointments.view-own`   |           Allowed        |           Denied          | Allowed (Own schedule     |   Allowed (Own bookings     |
    (past & upcoming)   |                             |                          |                           |  only via Policy)         |    only through  Policy)    |
------------------------|-----------------------------|--------------------------|---------------------------|---------------------------|-----------------------------|
    View all clinic     |   `appointments.view-all`   |           Allowed        | Allowed (Medical record   |              Denied       |          Denied             |
appointments( doctors ) |                             |                          |          hidden)          |                           |                             |
------------------------|-----------------------------|--------------------------|---------------------------|---------------------------|-----------------------------|
 Cancel own appointment |  `appointments.cancel-own`  | Denied(Uses `cancel-any`)| Denied (Uses `cancel-any`)|               Denied      | Allowed (Only if >= 6h      |
                        |                             |                          |                           |                           |before start & not completed)|
------------------------|-----------------------------|--------------------------|---------------------------|---------------------------|-----------------------------|
 Cancel any appointment |  `appointments.cancel-any`  | Allowed (Unless already  | Allowed (Any time before  |              Denied       |           Denied            |
                        |                             |         completed)       |     completion; Denied    |                           |                             |
                        |                             |                          |      once `completed`)    |                           |                             |
------------------------|-----------------------------|--------------------------|---------------------------|---------------------------|-----------------------------|
Mark patient as arrived | `appointments.mark-arrived` |           Allowed        |   Allowed (From `pending` |            Denied         |          Denied             |
                        |                             |                          |           or `confirmed`) |                           |                             |
------------------------|-----------------------------|--------------------------|---------------------------|---------------------------|-----------------------------|
Mark patient as no-show | `appointments.mark-no-show` |           Allowed        |      Allowed (Triggers    |        Allowed (Own       |          Denied             |
                        |                             |                          |     2-in-60-days check)   |       appointments only)  |                             |
------------------------|-----------------------------|--------------------------|---------------------------|---------------------------|-----------------------------|
 Complete appointment   |   `appointments.complete`   | Denied (Clinical action) |          Denied           | Allowed (Assigned         |          Denied             |
                        |                             |                          |                           |  doctor only)             |                             |
------------------------|-----------------------------|--------------------------|---------------------------|---------------------------|-----------------------------|
  Read medical record   |    `medical-records.view`   |           Allowed        |Denied (Strictly forbidden)|  Allowed (Own appointment |   Allowed (Own completed    |
(diagnosis&prescription)|                             |                          |                           |    only through Policy)   |appointment only through     |
                        |                             |                          |                           |                           |    Policy)                  |
------------------------|-----------------------------|--------------------------|---------------------------|---------------------------|-----------------------------|
Create / Update medical |   `medical-records.write`   |     Denied (Assigned     |Denied (Strictly forbidden)| Allowed (Assigned doctor  | Denied (Strictly forbidden) |
        record          |                             |     doctor only)         |                           |  ONLY through Policy)     |                             |
------------------------|-----------------------------|--------------------------|---------------------------|---------------------------|-----------------------------|
Create / Update medical |   `medical-records.write`   |     Denied (Assigned     |Denied (Strictly forbidden)|  Allowed (Assigned doctor | Denied (Strictly forbidden) |
        record          |                             |         doctor only)     |                           |  ONLY through Policy)     |                             |
________________________|_____________________________|__________________________|___________________________|___________________________|_____________________________|


=======================================================================================================================================================================

## 3. Entities, Relationships & Data Structure

### Architectural Justifications
1. **Separating `medical_records` from `appointments` (1:1 Relationship):**
   - **Strict Security & Data Isolation:** Receptionists constantly query `appointments` to manage schedules and patient arrivals, yet they are strictly forbidden from reading or modifying diagnoses and prescriptions. Isolating clinical notes in a dedicated table prevents accidental data exposure and enforces clean authorization via `MedicalRecordPolicy`.
   - **Database Normalization:** Upcoming, cancelled, and no-show appointments have no clinical records; separating `medical_records` prevents sparse `NULL` text columns in `appointments` and keeps high-traffic availability queries fast.
2. **Separating `doctor_profiles` from `users` (1:1 Relationship):**
   - Stores doctor-specific attributes (`slot_duration_minutes`: `30` or `45`, `bio`) without polluting `users` with nullable doctor-only columns for patients and receptionists. It also acts as the dedicated target row for pessimistic locking (`lockForUpdate()`) during concurrent bookings for that specific doctor.
3. **Weekly Schedule Storage (`doctor_schedules`):**
   - Stores each working day as a recurring interval linked to the doctor: `(doctor_id, day_of_week [0=Sunday..6=Saturday], start_time, end_time, is_active)`. This allows doctors to work specific days and hours (including split shifts if needed) while enabling Carbon to dynamically slice `[start_time, end_time)` by `slot_duration_minutes` for any requested date and subtract active booked slots.
4. **Dynamic Roles & Permissions:**
   - Managed through **Spatie Laravel Permission** tables (`roles`, `permissions`, `role_has_permissions`, `model_has_roles`, `model_has_permissions`) instead of a static `role` column on `users`, allowing runtime role creation and permission assignment without code changes.

### Tables & Columns
1-`users`: `id`, `first_name`, `last_name`, `email` *(unique)*, `password`, `phone` *(unique)*, `age`, `gender` *(enum: `male`, `female`)*, `restricted_until` *(datetime, nullable)*, `last_restriction_reset_at` *(datetime, nullable)*, `created_at`, `updated_at`.
2-`doctor_profiles`: `id`, `user_id` *(unique FK -> `users.id`)*, `slot_duration_minutes` *(`30` or `45`)*, `bio` *(text, nullable)*, `created_at`, `updated_at`.
3-`specialties`: `id`, `name` *(unique)*, `description` *(text, nullable)*, `created_at`, `updated_at`.
4-`doctor_specialty` *(Pivot Table `M:N`)*: `id`, `doctor_id` *(FK -> `users.id`)*, `specialty_id` *(FK -> `specialties.id`)*, unique composite index `(doctor_id, specialty_id)`.
5-`doctor_schedules`: `id`, `doctor_id` *(FK -> `users.id`)*, `day_of_week` *(`0..6`)*, `start_time` *(time)*, `end_time` *(time)*, `is_active` *(boolean)*, `created_at`, `updated_at`.
6-`appointments`: `id`, `patient_id` *(FK -> `users.id`)*, `doctor_id` *(FK -> `users.id`)*, `specialty_id` *(FK -> `specialties.id`)*, `booked_by` *(FK -> `users.id`)*, `appointment_date` *(date)*, `start_time` *(time)*, `end_time` *(time)*, `status` *(Backed Enum)*, `cancelled_by` *(FK -> `users.id`, nullable)*, `cancelled_at` *(datetime, nullable)*, `cancellation_reason` *(string, nullable)*, `arrived_at` *(datetime, nullable)*, `completed_at` *(datetime, nullable)*, `created_at`, `updated_at`.
7-`medical_records`: `id`, `appointment_id` *(unique FK -> `appointments.id`)*, `doctor_id` *(FK -> `users.id`)*, `diagnosis` *(text)*, `prescription` *(text, nullable)*, `procedures` *(text, nullable)*, `notes` *(text, nullable)*, `created_at`, `updated_at`.

### Entity Relationship Diagram (ERD)



=======================================================================================================================================================================

## 4. Unbreakable Business Rules
______________________________________________________________________________________________________________________________________________________________________
  |              Business Rule            |    When & Where Checked      | HTTP Code | Standard JSON Error Message |
--|---------------------------------------|------------------------------|-----------|--------------------------------------------------------------------------------|
1 | No booking in the past (date or start |         `FormRequest`      & |  `422`    | `"Appointments cannot be booked in the past."`                                 |
  |time earlier than current clinic time).| `AppointmentService::book()` |           |                                                                                |
--|---------------------------------------|------------------------------|-----------|--------------------------------------------------------------------------------|
2 | Selected specialty must belong to the | `AppointmentService::book()` |  `422`    |  `"The selected doctor does not practice this specialty."`                     |
  |             selected doctor.          |                              |           |                                                                                |
--|---------------------------------------|------------------------------|-----------|--------------------------------------------------------------------------------|
3 | Requested slot must fall within the   |  `SlotGeneratorService` &    |  `422`    | `"The requested time slot is outside the doctor's working schedule or invalid"`|
  | doctor's active weekly schedule and   | `AppointmentService::book()` |           |                                                                                |
  | match their slot grid (30 or 45` min).|                              |           |                                                                                |
--|---------------------------------------|------------------------------|-----------|--------------------------------------------------------------------------------|
4 | A doctor cannot have two active       | Inside `DB::transaction()` in|  `409`    | `"This time slot has already been booked for the selected doctor."`            |
  | (`pending`, `confirmed`, `arrived`)   | `AppointmentService::book()` |           |                                                                                |
  | overlapping appointments (protected   |                              |           |                                                                                |
  |         through `lockForUpdate`).     |                              |           |                                                                                |
--|---------------------------------------|------------------------------|-----------|--------------------------------------------------------------------------------|
5 | A patient cannot have two active      | Inside `DB::transaction()` in|  `409`    | `"You already have another appointment scheduled during this time slot."`      |
  | overlapping appointments at the same  |  `AppointmentService::book()`|           |                                                                                |
  | time (even with different doctors).   |                              |           |                                                                                |
--|---------------------------------------|------------------------------|-----------|--------------------------------------------------------------------------------|
6 |         Restricted patient            | `AppointmentService::book()` |   `403`   | `"Your account is temporarily restricted from self-booking until {date}.`      |
  | (`restricted_until > now()`) cannot   |                              |           |  ` Please contact reception."`                                                 |
  | self-book; Receptionist and Admin     |                              |           |                                                                                |
  |             bypass this rule.         |                              |           |                                                                                |
--|---------------------------------------|------------------------------|-----------|--------------------------------------------------------------------------------|
7 | Patient cancellation is only allowed  |`AppointmentService::cancel()`|  `422`    | `"Appointments can only be cancelled at least 6 hours in advance.`             |
  | at least `6 hours` before appointment |                              |           |  ` Please contact reception."`                                                 |
  | start time; Receptionist and Admin    |                              |           |                                                                                |
  |         bypass this rule.             |                              |           |                                                                                |
--|---------------------------------------|------------------------------|-----------|--------------------------------------------------------------------------------|
8 | Once an appointment is `completed`,   |      `AppointmentService`    |  `422`    | `"Cannot modify or cancel an appointment that is already {status}."`           |
  | `cancelled`, or `no_show`, nobody     |         (State Machine)      |           |                                                                                |
  | (including Receptionist) can cancel   |                              |           |                                                                                |
  | or alter its appointment status.      |                              |           |                                                                                |
--|---------------------------------------|------------------------------|-----------|--------------------------------------------------------------------------------|
9 | Accumulating 2 `no_show` appointments |`RestrictionService::evaluate`|  `200`    | Updates status, applies restriction automatically,                             |
  |  within a 60-day window automatically |     inside `markNoShow()`    |           | and includes restriction notice in response.                                   |
  |  restricts the patient for 14 days    |                              |           |                                                                                | 
  |(`restricted_until=now()->addDays(14)`)|                              |           |                                                                                |
--|---------------------------------------|------------------------------|-----------|--------------------------------------------------------------------------------|
10| Only the assigned doctor of an        | Permission middleware +      |  `403`    | `"You are not authorized to access or modify this medical record."`            |
  |appointment can create/edit its medical|  `MedicalRecordPolicy`       |           |                                                                                |
  | record (Admin & Patient read-only;    |                              |           |                                                                                |
  |      Receptionist strictly denied).   |                              |           |                                                                                |
--|---------------------------------------|------------------------------|-----------|--------------------------------------------------------------------------------|
11| Doctors can only view their own       |     Query scoping +          |  `403`    | `"You are not authorized to view this appointment."`                           |
  | appointments; Patients can only view  |         `AppointmentPolicy`  |           |                                                                                |
  |    their own appointments.            |                              |           |                                                                                |
--|---------------------------------------|------------------------------|-----------|--------------------------------------------------------------------------------|
12| The primary `admin` role and seeded   |         `RoleService`        |   `403`   | `"The primary Admin role or account cannot be modified or deleted."`           |
  | Super Admin account are protected     |     & `UserRoleController`   |           |                                                                                |
  | from deletion, modification,          |                              |           |                                                                                |
  | or permission revocation.             |                              |           |                                                                                |
--|---------------------------------------|------------------------------|-----------|--------------------------------------------------------------------------------|

## 5. Appointment Statuses & State Transition Machine

Statuses are defined as a **PHP Backed Enum** (`App\Enums\AppointmentStatus`): `pending`, `confirmed`, `arrived`, `completed`, `cancelled`, `no_show`.
______________________________________________________________________________________________________________________________________________________
Current Status | Allowed Next Status| Authorized Role(s)  | Notes & Conditions                                                                        |
---------------|--------------------|---------------------|-------------------------------------------------------------------------------------------|
    `pending`  |   `confirmed`      | Receptionist, Admin | Optional confirmation step if manual approval is used.                                    |
---------------|--------------------|---------------------|-------------------------------------------------------------------------------------------|
    `pending`  |    `arrived`       | Receptionist, Admin | Direct patient check-in upon arrival at the clinic.                                       |
---------------|--------------------|---------------------|-------------------------------------------------------------------------------------------|
    `pending`  |    `cancelled`     | Patient (>= 6h),    | Immediately releases the slot for new bookings.                                           |
               |                    | Receptionist, Admin |                                                                                           |
---------------|--------------------|---------------------|-------------------------------------------------------------------------------------------|
    `pending`  |    `no_show`       | Receptionist, Doctor| Allowed after appointment start time; triggers 60-day restriction check.                  |
               |                    | (own), Admin        |                                                                                           |
---------------|--------------------|---------------------|-------------------------------------------------------------------------------------------|
  `confirmed`  |    `arrived`       | Receptionist, Admin | Records `arrived_at` timestamp when patient checks in.                                    |
---------------|--------------------|---------------------|-------------------------------------------------------------------------------------------|
  `confirmed`  |    `cancelled`     | Patient (>= 6h),    | Immediately releases the slot for new bookings.                                           |
               |                    | Receptionist, Admin |                                                                                           |
---------------|--------------------|---------------------|-------------------------------------------------------------------------------------------|
  `confirmed`  |    `no_show`       | Receptionist, Doctor| Triggers automatic 14-day restriction evaluation.                                         |
               |                    |   (own), Admin      |                                                                                           |
---------------|--------------------|---------------------|-------------------------------------------------------------------------------------------|
   `arrived`   |     `completed`    | Doctor              | Triggered when doctor submits diagnosis, prescription, and procedures.                    |
               |                    |assigned doctor ONLY |                                                                                           |
---------------|--------------------|---------------------|-------------------------------------------------------------------------------------------|
   `arrived`   |    `cancelled`     | Receptionist, Admin | Allowed only before the doctor marks the visit `completed`.                               |
---------------|--------------------|---------------------|-------------------------------------------------------------------------------------------|
  `completed`  |  (Terminal — None) |       Nobody        | Appointment status is permanently locked;assigned doctor may still edit `medical_record`. |
---------------|--------------------|---------------------|-------------------------------------------------------------------------------------------|
  `cancelled`  |  (Terminal — None) |        Nobody       | Immutable historical record; slot is already released.                                    |
---------------|--------------------|---------------------|-------------------------------------------------------------------------------------------|
   `no_show`   |  (Terminal — None) |        Nobody       | Immutable historical record counted toward the 60-day restriction window.                 |
---------------|--------------------|---------------------|-------------------------------------------------------------------------------------------|


## 6. Clarifying Questions for the Client & Engineering Assumptions

1. **Question:** If the Admin updates a doctor's weekly working hours (e.g., changing Tuesday from `10:00–16:00` to `12:00–16:00`), what should happen to future appointments already booked between `10:00` and `12:00`?
   - **Engineering Assumption:** Schedule updates apply strictly to **new bookings and future slot generation** and never delete or auto-cancel existing bookings. Instead, the API response returns `conflicting_appointments_count` and the list of affected appointment IDs so Reception can proactively contact those patients to reschedule or cancel.
2. **Question:** When a patient books an appointment through the app, does it start in `pending` or `confirmed` status?
   - **Engineering Assumption:** Self-booked and reception-booked appointments start as **`confirmed`** immediately once validated (while `pending` remains supported in the state machine and filters). Both `pending` and `confirmed` reserve the time slot equally.
3. **Question:** After an Admin lifts a patient's restriction early (or after the 14-day restriction expires), do the previous 2 no-shows still count within the 60-day window (which would re-restrict the patient on their next single no-show)?
   - **Engineering Assumption:** No. We store `last_restriction_reset_at` on `users` and evaluate no-shows from `max(now()->subDays(60), last_restriction_reset_at)`, ensuring a patient must accumulate **2 new no-shows** after returning to good standing before being restricted again.
4. **Question:** Can a doctor update a medical record after marking the appointment `completed` (e.g., to fix a prescription typo)?
   - **Engineering Assumption:** Yes, **only the assigned doctor** of that appointment may update the linked `medical_record` after completion, while the appointment's `status` remains permanently locked as `completed`.
5. **Question:** When a receptionist books an appointment for a walk-in patient who does not have an account yet, should it be done via two separate endpoints or a single combined request?
   - **Engineering Assumption:** We provide a dedicated `POST /api/patients` endpoint to register the patient and return `patient_id`, **and** also allow `POST /api/appointments` to accept a nested `new_patient` payload inside the same transaction for a seamless reception workflow.
6. **Question:** What if a receptionist forgets to mark a patient as `arrived` before the patient enters the doctor's room?
   - **Engineering Assumption:** While `arrived -> completed` is the primary clinical flow, if an appointment is scheduled for today in `confirmed` status and the assigned doctor saves the medical record to complete it, the system automatically populates `arrived_at` and transitions the appointment to `completed` so clinical work is never blocked.

   ---

## 7. Analysis Revision Log (Changes Discovered During Implementation)
_______________________________________________________________________________________________________________________________________________________________________
     Date   |  Section Updated  |                                               Change Description & Reason                                                            |
------------|-------------------|--------------------------------------------------------------------------------------------------------------------------------------|
 2026-12-08 | Section 1 (Item 3)| Replaced the standalone `ApiResponse` trait with three `public static` methods (`success`, `error`, and `pagination`) directly on the|
            |                   | base `App\Http\Controllers\Controller` class so both controllers (`self::success()`) and global exception handlers in                |
            |                   |`bootstrap/app.php` (`Controller::error()`) share a single unified response mechanism without trait duplication.                      |
____________|___________________|______________________________________________________________________________________________________________________________________|