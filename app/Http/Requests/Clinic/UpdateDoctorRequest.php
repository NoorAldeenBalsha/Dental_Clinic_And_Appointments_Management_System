<?php

namespace App\Http\Requests\Clinic;

use App\Enums\Gender;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateDoctorRequest extends FormRequest
{
    public function authorize(): bool {
        return true;
    }

    public function rules(): array {
        $doctorId = $this->route('doctor')?->id;

        return [
            'first_name' => ['sometimes', 'required', 'string', 'max:100'],
            'last_name' => ['sometimes', 'required', 'string', 'max:100'],
            'email' => ['sometimes', 'required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($doctorId)],
            'phone' => ['sometimes', 'required', 'string', 'max:20', Rule::unique('users', 'phone')->ignore($doctorId)],
            'age' => ['sometimes', 'required', 'integer', 'min:23', 'max:100'],
            'gender' => ['sometimes', 'required', Rule::enum(Gender::class)],
            'slot_duration_minutes' => ['sometimes', 'required', 'integer', Rule::in([30, 45])],
            'bio' => ['nullable', 'string', 'max:1000'],
        ];
    }
}