<?php

namespace App\Models;

use App\Enums\AppointmentStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Appointment extends Model
{
    use HasFactory;

    protected $fillable = [
        'patient_id',
        'doctor_id',
        'specialty_id',
        'booked_by',
        'appointment_date',
        'start_time',
        'end_time',
        'status',
        'cancelled_by',
        'cancelled_at',
        'cancellation_reason',
        'arrived_at',
        'completed_at',
    ];

    protected function casts(): array {
        return [
            'appointment_date' => 'date:Y-m-d',
            'status' => AppointmentStatus::class,
            'cancelled_at' => 'datetime',
            'arrived_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    // Scope appointments that actively reserve a time slot.
    public function scopeActive(Builder $query): Builder {
        return $query->whereIn('status', AppointmentStatus::activeValues());
    }

    public function patient(): BelongsTo {
        return $this->belongsTo(User::class, 'patient_id');
    }

    public function doctor(): BelongsTo {
        return $this->belongsTo(User::class, 'doctor_id');
    }

    public function specialty(): BelongsTo {
        return $this->belongsTo(Specialty::class, 'specialty_id');
    }

    public function bookedBy(): BelongsTo {
        return $this->belongsTo(User::class, 'booked_by');
    }

    public function cancelledBy(): BelongsTo {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function medicalRecord(): HasOne {
        return $this->hasOne(MedicalRecord::class, 'appointment_id');
    }
}