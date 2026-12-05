<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DoctorProfile extends Model
{
    use HasFactory;

    protected $fillable = [ 'user_id', 'slot_duration_minutes', 'bio',];

    protected function casts(): array{
        return ['slot_duration_minutes' => 'integer',];
    }

    public function user(): BelongsTo{
        return $this->belongsTo(User::class, 'user_id');
    }
}