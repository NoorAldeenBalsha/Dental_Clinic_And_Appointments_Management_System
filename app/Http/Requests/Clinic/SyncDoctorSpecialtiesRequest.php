<?php

namespace App\Http\Requests\Clinic;

use Illuminate\Foundation\Http\FormRequest;

class SyncDoctorSpecialtiesRequest extends FormRequest
{
    public function authorize(): bool {
        return true;
    }

    public function rules(): array {
        return [
            'specialty_ids' => ['required', 'array', 'min:1'],
            'specialty_ids.*' => ['required', 'integer', 'distinct', 'exists:specialties,id'],
        ];
    }
}