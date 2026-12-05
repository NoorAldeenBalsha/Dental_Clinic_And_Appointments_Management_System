<?php

namespace App\Models;

use App\Enums\Gender;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;
use Tymon\JWTAuth\Contracts\JWTSubject;

class User extends Authenticatable implements JWTSubject
{
    use HasFactory, Notifiable, HasRoles;

    // Guard name used by Spatie Laravel Permission.
    protected string $guard_name = 'api';

    protected $fillable = [
        'first_name',
        'last_name',
        'email',
        'phone',
        'age',
        'gender',
        'password',
        'restricted_until',
        'last_restriction_reset_at',
    ];

    protected $hidden = ['password', 'remember_token',];

    protected function casts(): array {
        return [
            'age' => 'integer',
            'gender' => Gender::class,
            'password' => 'hashed',
            'restricted_until' => 'datetime',
            'last_restriction_reset_at' => 'datetime',
        ];
    }

    public function getJWTIdentifier(): mixed { 
        return $this->getKey();
    }

    public function getJWTCustomClaims(): array { 
        return []; 
    }

    protected function fullName(): Attribute {
        return Attribute::make( get: fn (): string => trim("{$this->first_name} {$this->last_name}"),);
    }

    public function isRestricted(): bool {
        return $this->restricted_until !== null && $this->restricted_until->isFuture();
    }

    public function doctorProfile(): HasOne {
        return $this->hasOne(DoctorProfile::class, 'user_id');
    }

    public function specialties(): BelongsToMany {
        return $this->belongsToMany(Specialty::class, 'doctor_specialty', 'doctor_id', 'specialty_id')->withTimestamps();
    }

    public function schedules(): HasMany {
        return $this->hasMany(DoctorSchedule::class, 'doctor_id');
    }

    public function patientAppointments(): HasMany {
        return $this->hasMany(Appointment::class, 'patient_id');
    }

    public function doctorAppointments(): HasMany {
        return $this->hasMany(Appointment::class, 'doctor_id');
    }

    public function bookedAppointments(): HasMany {
        return $this->hasMany(Appointment::class, 'booked_by');
    }

    public function medicalRecords(): HasMany {
        return $this->hasMany(MedicalRecord::class, 'doctor_id');
    }
}
