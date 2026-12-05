<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Specialty extends Model
{
    use HasFactory;

    protected $fillable = [ 'name','description',];

    public function doctors(): BelongsToMany{
        return $this->belongsToMany(User::class, 'doctor_specialty', 'specialty_id', 'doctor_id') ->withTimestamps();
    }

    public function appointments(): HasMany{
        return $this->hasMany(Appointment::class, 'specialty_id');
    }
}