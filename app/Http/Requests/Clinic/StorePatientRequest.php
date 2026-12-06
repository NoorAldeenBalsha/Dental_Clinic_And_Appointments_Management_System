<?php

namespace App\Http\Requests\Clinic;

use App\Enums\Gender;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePatientRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['required', 'string', 'max:20', 'unique:users,phone'],
            'age' => ['required', 'integer', 'min:1', 'max:120'],
            'gender' => ['required', Rule::enum(Gender::class)],
            'password' => ['sometimes', 'string', 'min:8'],
        ];
    }
}