<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DoctorResource extends JsonResource
{
    public function toArray(Request $request): array {
        return [
            'id' => $this->id,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'full_name' => $this->full_name,
            'email' => $this->email,
            'phone' => $this->phone,
            'age' => $this->age,
            'gender' => $this->gender?->value,
            'slot_duration_minutes' => $this->whenLoaded(
                'doctorProfile',
                fn () => $this->doctorProfile?->slot_duration_minutes
            ),
            'bio' => $this->whenLoaded(
                'doctorProfile',
                fn () => $this->doctorProfile?->bio
            ),
            'specialties' => SpecialtyResource::collection($this->whenLoaded('specialties')),
            'schedules' => DoctorScheduleResource::collection($this->whenLoaded('schedules')),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}