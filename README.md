# Dental Clinic & Appointments Management System API

A RESTful backend API built with **Laravel** for managing dental clinic operations, including JWT authentication, dynamic Role-Based Access Control (RBAC), specialty and doctor weekly scheduling, concurrency-safe appointment booking, no-show restriction enforcement, and strictly isolated medical records.

================================================================================================================================

## Tech Stack

- **Framework:** Laravel 11 / 12 (PHP 8.3+)
- **Authentication:** Stateless JWT (`tymon/jwt-auth`)
- **Authorization:** Dynamic RBAC (`spatie/laravel-permission` on `api` guard) + Laravel Policies
- **Database:** MySQL / MariaDB / SQLite
- **Architecture:** Thin Controllers, FormRequest Validation, Dedicated Service Layer, Eloquent API Resources, and Centralized Exception Handling

================================================================================================================================

## Core Features & Business Rules

1. **JWT Authentication:** Patient self-registration, login, profile inspection (`/auth/me`), token refresh, and token invalidation on logout.
2. **Dynamic RBAC Administration:** Admins can dynamically create/update/delete custom roles, assign or revoke granular permissions, and assign roles to users. The primary `admin` role is protected against modification or deletion (`403 Forbidden`).
3. **Doctor Profiles & Slot Generation:**
   - Doctors support `30`-minute or `45`-minute consultation durations and multiple specialties.
   - Public available-slots endpoint dynamically slices a doctor's active weekly schedule for a given date and subtracts existing active bookings.
   - Updating a doctor's weekly schedule automatically detects and reports any conflicting future appointments.
4. **Concurrency-Safe Appointment Booking:**
   - Wrapped inside `DB::transaction` with pessimistic row locking (`lockForUpdate()`) to prevent double-booking race conditions (`409 Conflict`).
   - Supports patient self-booking as well as receptionist/admin booking for existing or newly registered walk-in patients.
5. **Cancellation & No-Show Policy:**
   - Patients can cancel appointments only at least **6 hours** before the scheduled start time (`422` otherwise); Receptionists and Admins can cancel anytime before completion.
   - Marking an appointment as `no_show` checks the patient's history over the past **60 days**; accumulating **2 no-shows** automatically restricts the patient from self-booking for **14 days** (`403 Forbidden`). Only an Admin can manually lift the restriction.
6. **Medical Record Security Isolation:**
   - Only the **assigned doctor** of an appointment can create or update its medical record (`MedicalRecordPolicy`), which automatically transitions the appointment status to `completed`.
   - Receptionists are strictly blocked (`403 Forbidden`) from viewing medical record endpoints, and `medical_record` payloads are omitted from receptionist appointment listings.

================================================================================================================================

## Installation & Setup

### 1. Clone the Repository & Install Dependencies
```bash
git clone [https://github.com/NoorAldeenBalsha/Dental_Clinic_And_Appointments_Management_System.git](https://github.com/NoorAldeenBalsha/Dental_Clinic_And_Appointments_Management_System.git)
cd Dental_Clinic_And_Appointments_Management_System
composer install 
```

### 2. Configure Environment & Secrets
```bash
cp .env.example .env
php artisan key:generate
php artisan jwt:secret
```
Configure your database connection in `.env` (or use the default SQLite/MySQL setup).

### 3. Run Migrations & Seed Demo Data
```bash
php artisan migrate:fresh --seed
```
This seeds all permissions, the 4 default roles `(admin, receptionist, doctor, patient)`, 5 dental specialties, demo staff/doctors/patients, and sample appointments.

### 4. Start the Local Server
```bash
php artisan serve
```
The API will be available at:`http://127.0.0.1:8000/api`

================================================================================================================================

## Seeded Demo Accounts

All seeded accounts share the password: Password123!
___________________________________________________________________________________________________________________________________________
    Role    |	    Name	            Email	     |  Password  |	Notes                                                                 |
------------|----------------|-----------------------|------------|-----------------------------------------------------------------------|
    Admin   | System Admin	 |   admin@clinic.com	 |Password123!|	Full access to RBAC, doctors, specialties, and unrestricting patients |
------------|----------------|-----------------------|------------|-----------------------------------------------------------------------|
Receptionist| Lina Hassan	 |receptionist@clinic.com|Password123!| Registers patients, manages clinic bookings/arrivals; blocked         |
            |                |                       |            | from medical records                                                  |
------------|----------------|-----------------------|------------|-----------------------------------------------------------------------|
    Doctor  |Dr.Ahmad Mansour|dr.ahmad@clinic.com    |Password123!| ID 3 • 30 min slots • Orthodontics & Cosmetic Dentistry               |
------------|----------------|-----------------------|------------|-----------------------------------------------------------------------|
    Doctor  |Dr.Sara Khoury	 |dr.sara@clinic.com	 |Password123!|	ID 4 • 45 min slots • Oral Surgery, Implants & Endodontics            |
------------|----------------|-----------------------|------------|-----------------------------------------------------------------------|
    Patient	|  Omar Al-Ali	 |patient1@clinic.com	 |Password123!|	ID 5 • Active patient with completed & upcoming appointments          |
------------|----------------|-----------------------|------------|-----------------------------------------------------------------------|
    Patient	|  Maya Darwish	 |patient2@clinic.com	 |Password123!|	ID 6 • Active patient with upcoming appointment                       |
------------|----------------|-----------------------|------------|-----------------------------------------------------------------------|
    Patient | Khaled Nasser  | restricted@clinic.com |Password123!|	ID 7 • Restricted for 14 days (2 no-shows within 60 days)             |
(Restricted)|                |                       |            |                                                                       |
------------|----------------|-----------------------|------------|-----------------------------------------------------------------------|
____________|________________|_______________________|____________|_______________________________________________________________________|

================================================================================================================================

## Seeded Doctors Weekly Schedules
____________________________________________________________________________________________________
|         Doctor   | ID |  Slot Duration |             Working Days              |  Working Hours   |
|------------------|----|----------------|---------------------------------------|------------------|
| Dr.Ahmad Mansour | 3  |     30 mins    | Sunday (0), Tuesday (2), Thursday (4) |09:00 – 15:00     |
|------------------|----|----------------|---------------------------------------|------------------|
| Dr.Sara Khoury   | 4  |     45 mins    |        Monday (1), Wednesday (3)      | 10:00 - 16:00    |
|------------------|----|----------------|---------------------------------------|------------------|
|__________________|____|________________|_______________________________________|__________________|

================================================================================================================================

## Testing with Postman

1. Open **Postman** and click **Import**.
2. Import the collection file located at `postman/Dental Clinic & Appointments API.postman_collection.json`.
3. Collection variables are pre-configured:
   - `base_url`: `[http://127.0.0.1:8000/api](http://127.0.0.1:8000/api)`
   - `token`: Automatically populated via Post-response script whenever you run **Login** or **Register Patient**.
4. Each request includes saved response **Examples** demonstrating expected success (`200`, `201`) and authorization/validation (`403`, `409`, `422`) responses across different user roles.

================================================================================================================================

## Recommended End-to-End Verification Flow

1. **Public:** Query `GET /specialties`, `GET /doctors?specialty_id=1`, and `GET /doctors/3/available-slots?date=2026-12-10` (use any upcoming Thursday).
2. **Admin (`admin@clinic.com`):** Create/update/delete a custom role, verify `DELETE /roles/1` returns `403`, and create a specialty or doctor.
3. **Restricted Patient (`restricted@clinic.com`):** Attempt `POST /appointments` to verify `403 Forbidden`.
4. **Active Patient (`patient1@clinic.com`):** Book a valid slot (`201`), repeat the same slot to verify `409 Conflict`, and test the 6-hour cancellation rule (`422` within 6 hours vs. `200` in advance).
5. **Receptionist (`receptionist@clinic.com`):** Register a patient, book on behalf of restricted patient `ID 7` (`201`), mark arrival (`POST /appointments/{id}/arrive`), and verify `GET /appointments/1/medical-record` returns `403 Forbidden`.
6. **Doctor (`dr.ahmad@clinic.com` / `dr.sara@clinic.com`):** Verify a doctor cannot write a medical record for another doctor's appointment (`403`), then write a medical record for their own appointment (`201 Created` + automatic `completed` transition).

================================================================================================================================

## API Endpoints Overview

### 1. Authentication
- `POST /api/auth/register` — Register a new patient account
- `POST /api/auth/login` — Authenticate and receive a JWT token
- `GET /api/auth/me` — Get current authenticated user profile, roles, and permissions
- `POST /api/auth/refresh` — Refresh JWT access token
- `POST /api/auth/logout` — Invalidate current JWT token

### 2. Roles & Permissions (Admin)
- `GET /api/permissions` — List all system permissions
- `GET /api/roles` — List all roles
- `POST /api/roles` — Create a dynamic role with permissions
- `GET /api/roles/{role}` — Show role details
- `GET /api/roles/{role}/permissions` — List permissions assigned to a role
- `PUT /api/roles/{role}` — Update role and sync permissions
- `POST /api/roles/{role}/permissions` — Assign additional permissions to a role
- `DELETE /api/roles/{role}/permissions` — Revoke permissions from a role
- `DELETE /api/roles/{role}` — Delete a custom role
- `POST /api/users/{user}/assign-role` — Assign a role to a user

### 3. Doctors, Specialties & Patients
- `GET /api/specialties` — List all dental specialties *(Public)*
- `POST /api/specialties` — Create a specialty *(Admin)*
- `GET /api/doctors` — List/filter doctors by specialty or working day *(Public)*
- `GET /api/doctors/{doctor}` — View doctor profile and schedule *(Public)*
- `GET /api/doctors/{doctor}/available-slots?date=YYYY-MM-DD` — Get available time slots *(Public)*
- `POST /api/doctors` — Create doctor profile, specialties, and weekly schedules *(Admin)*
- `PUT /api/doctors/{doctor}/schedules` — Update doctor weekly schedules *(Admin)*
- `GET /api/patients` — List/search patients *(Receptionist / Admin)*
- `POST /api/patients` — Register a walk-in patient *(Receptionist / Admin)*
- `POST /api/patients/{patient}/unrestrict` — Lift 14-day booking restriction *(Admin)*

### 4. Appointments
- `POST /api/appointments` — Book an appointment (self or staff-assisted)
- `GET /api/my-appointments` — List authenticated patient's or doctor's own appointments
- `GET /api/appointments` — List all clinic appointments *(Receptionist / Admin)*
- `GET /api/appointments/{appointment}` — View appointment details
- `POST /api/appointments/{appointment}/cancel` — Cancel an appointment
- `POST /api/appointments/{appointment}/confirm` — Confirm a pending appointment
- `POST /api/appointments/{appointment}/arrive` — Mark patient arrival
- `POST /api/appointments/{appointment}/no-show` — Mark appointment as no-show

### 5. Medical Records
- `GET /api/appointments/{appointment}/medical-record` — View medical record *(Assigned Doctor, Completed Patient, Admin)*
- `POST /api/appointments/{appointment}/medical-record` — Create/update medical record and complete visit *(Assigned Doctor Only)*

================================================================================================================================

## Standardized Response Envelope

All endpoints return a consistent JSON structure:

```json
{
  "success": true,
  "message": "Appointment booked successfully.",
  "data": {},
  "errors": null
}
```

================================================================================================================================