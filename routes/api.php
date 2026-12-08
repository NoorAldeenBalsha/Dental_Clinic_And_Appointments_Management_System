<?php

use App\Http\Controllers\Api\Auth\AuthController;
use App\Http\Controllers\Api\Clinic\DoctorController;
use App\Http\Controllers\Api\Clinic\PatientController;
use App\Http\Controllers\Api\Clinic\SpecialtyController;
use App\Http\Controllers\Api\RBAC\PermissionController;
use App\Http\Controllers\Api\RBAC\RoleController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\Clinic\AppointmentController;
use App\Http\Controllers\Api\Clinic\MedicalRecordController;

// Public Authentication Routes
Route::prefix('auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);

    Route::middleware('auth:api')->group(function () {
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/refresh', [AuthController::class, 'refresh']);
        Route::post('/logout', [AuthController::class, 'logout']);
    });
});

// Public Clinic Catalog & Available Slots Exploration (Guest & Authenticated)
Route::get('/specialties', [SpecialtyController::class, 'index']);
Route::get('/specialties/{specialty}', [SpecialtyController::class, 'show']);

Route::get('/doctors', [DoctorController::class, 'index']);
Route::get('/doctors/{doctor}', [DoctorController::class, 'show']);
Route::get('/doctors/{doctor}/available-slots', [DoctorController::class, 'availableSlots']);

// Protected Routes
Route::middleware('auth:api')->group(function () {
    // Dynamic Roles & Permissions Management (RBAC)
    Route::get('/permissions', [PermissionController::class, 'index'])->middleware('permission:permissions.view-all');

    Route::prefix('roles')->group(function () {
        Route::get('/', [RoleController::class, 'index'])->middleware('permission:roles.view-all');
        Route::post('/', [RoleController::class, 'store'])->middleware('permission:roles.create');
        Route::get('/{role}', [RoleController::class, 'show'])->middleware('permission:roles.view');
        Route::put('/{role}', [RoleController::class, 'update'])->middleware('permission:roles.update');
        Route::delete('/{role}', [RoleController::class, 'destroy'])->middleware('permission:roles.delete');
        Route::get('/{role}/permissions', [RoleController::class, 'permissions'])->middleware('permission:roles.view-permissions');
        Route::post('/{role}/permissions', [RoleController::class, 'assignPermissions'])->middleware('permission:roles.assign-permission');
        Route::delete('/{role}/permissions', [RoleController::class, 'removePermissions'])->middleware('permission:roles.remove-permission');
    });

    Route::post('/users/{user}/assign-role', [RoleController::class, 'assignToUser'])->middleware('permission:users.assign-role');

    // Specialties Management
    Route::post('/specialties', [SpecialtyController::class, 'store'])->middleware('permission:specialties.create');
    Route::put('/specialties/{specialty}', [SpecialtyController::class, 'update'])->middleware('permission:specialties.update');
    Route::delete('/specialties/{specialty}', [SpecialtyController::class, 'destroy'])->middleware('permission:specialties.delete');

    // Doctors & Schedules Management
    Route::post('/doctors', [DoctorController::class, 'store'])->middleware('permission:doctors.create');
    Route::put('/doctors/{doctor}', [DoctorController::class, 'update'])->middleware('permission:doctors.update');
    Route::delete('/doctors/{doctor}', [DoctorController::class, 'destroy'])->middleware('permission:doctors.delete');
    Route::post('/doctors/{doctor}/specialties', [DoctorController::class, 'syncSpecialties'])->middleware('permission:doctors.sync-specialties');
    Route::put('/doctors/{doctor}/schedules', [DoctorController::class, 'updateSchedules'])->middleware('permission:doctors.manage-schedules');

    // Patients Management (Receptionist & Admin)
    Route::get('/patients', [PatientController::class, 'index'])->middleware('permission:patients.view-all');
    Route::post('/patients', [PatientController::class, 'store'])->middleware('permission:patients.create');
    Route::post('/patients/{patient}/unrestrict', [PatientController::class, 'unrestrict'])->middleware('permission:patients.unrestrict');
});

// Appointments Management & State Transitions
Route::get('/appointments', [AppointmentController::class, 'index'])->middleware('permission:appointments.view-all');
Route::get('/my-appointments', [AppointmentController::class, 'myAppointments'])->middleware('permission:appointments.view-own');
Route::post('/appointments', [AppointmentController::class, 'store'])->middleware('permission:appointments.book-self|appointments.book-any');
Route::get('/appointments/{appointment}', [AppointmentController::class, 'show'])->middleware('permission:appointments.view-own|appointments.view-all');
Route::post('/appointments/{appointment}/cancel', [AppointmentController::class, 'cancel'])->middleware('permission:appointments.cancel-own|appointments.cancel-any');
Route::post('/appointments/{appointment}/confirm', [AppointmentController::class, 'confirm'])->middleware('permission:appointments.mark-arrived');
Route::post('/appointments/{appointment}/arrive', [AppointmentController::class, 'markArrived'])->middleware('permission:appointments.mark-arrived');
Route::post('/appointments/{appointment}/no-show', [AppointmentController::class, 'markNoShow'])->middleware('permission:appointments.mark-no-show');
Route::post('/appointments/{appointment}/no-show', [AppointmentController::class, 'markNoShow'])->middleware('permission:appointments.mark-no-show');

// Medical Records Management
Route::get('/appointments/{appointment}/medical-record', [MedicalRecordController::class, 'show']) ->middleware('permission:medical-records.view');
Route::post('/appointments/{appointment}/medical-record', [MedicalRecordController::class, 'upsert']) ->middleware('permission:medical-records.write');
