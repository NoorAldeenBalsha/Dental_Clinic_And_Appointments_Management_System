<?php

namespace App\Http\Requests\Clinic;

use App\Enums\DayOfWeek;
use App\Enums\Gender;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDoctorRequest extends FormRequest
{
    public function authorize(): bool {
        return true;
    }

    public function rules(): array {
        return [
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['required', 'string', 'max:20', 'unique:users,phone'],
            'age' => ['required', 'integer', 'min:23', 'max:100'],
            'gender' => ['required', Rule::enum(Gender::class)],
            'password' => ['required', 'string', 'min:8'],
            'slot_duration_minutes' => ['required', 'integer', Rule::in([30, 45])],
            'bio' => ['nullable', 'string', 'max:1000'],
            'specialty_ids' => ['required', 'array', 'min:1'],
            'specialty_ids.*' => ['required', 'integer', 'distinct', 'exists:specialties,id'],
            'schedules' => ['sometimes', 'array'],
            'schedules.*.day_of_week' => ['required_with:schedules', 'integer', Rule::enum(DayOfWeek::class)],
            'schedules.*.start_time' => ['required_with:schedules', 'date_format:H:i'],
            'schedules.*.end_time' => ['required_with:schedules', 'date_format:H:i', 'after:schedules.*.start_time'],
            'schedules.*.is_active' => ['sometimes', 'boolean'],
        ];
    }
}