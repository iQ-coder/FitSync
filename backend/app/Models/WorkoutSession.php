<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkoutSession extends Model
{
    protected $primaryKey = 'session_id';

    protected $fillable = ['athlete_id', 'training_plan_id', 'session_date', 'duration_minutes', 'status', 'notes'];

    protected $casts = [
        'session_date' => 'date:Y-m-d',
        'duration_minutes' => 'integer',
    ];

    public function plan(): BelongsTo
    {
        return $this->belongsTo(TrainingPlan::class, 'training_plan_id', 'training_plan_id');
    }
}
