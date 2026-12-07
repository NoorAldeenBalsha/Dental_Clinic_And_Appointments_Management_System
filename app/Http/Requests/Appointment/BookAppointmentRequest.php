<?php

namespace App\Http\Requests\Appointment;

use App\Enums\Gender;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BookAppointmentRequest extends FormRequest
{
    public function authorize(): bool {
        return true;
    }

    public function rules(): array {
        return [
            'doctor_id' => ['required', 'integer', 'exists:users,id'],
            'specialty_id' => ['required', 'integer', 'exists:specialties,id'],
            'appointment_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'start_time' => ['required', 'date_format:H:i'],

            // Used by Receptionist/Admin when booking for an existing patient
            'patient_id' => ['sometimes', 'integer', 'exists:users,id', 'prohibits:new_patient'],

            // Optional nested payload allowing Receptionist/Admin to register a walk-in patient inline
            'new_patient' => ['sometimes', 'array', 'prohibits:patient_id'],
            'new_patient.first_name' => ['required_with:new_patient', 'string', 'max:100'],
            'new_patient.last_name' => ['required_with:new_patient', 'string', 'max:100'],
            'new_patient.email' => ['required_with:new_patient', 'string', 'email', 'max:255', 'unique:users,email'],
            'new_patient.phone' => ['required_with:new_patient', 'string', 'max:20', 'unique:users,phone'],
            'new_patient.age' => ['required_with:new_patient', 'integer', 'min:1', 'max:120'],
            'new_patient.gender' => ['required_with:new_patient', Rule::enum(Gender::class)],
            'new_patient.password' => ['sometimes', 'string', 'min:8'],
        ];
    }
}