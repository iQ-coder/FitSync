<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GymAttendance extends Model
{
    protected $primaryKey = 'attendance_id';

    protected $fillable = ['gym_id', 'athlete_id', 'booking_id', 'membership_id', 'check_in_time'];

    protected $casts = ['check_in_time' => 'datetime'];

    public function gym(): BelongsTo
    {
        return $this->belongsTo(Gym::class, 'gym_id', 'gym_id');
    }

    public function athlete(): BelongsTo
    {
        return $this->belongsTo(Athlete::class, 'athlete_id', 'athlete_id');
    }
}
