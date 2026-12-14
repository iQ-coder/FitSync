<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TrainingLog extends Model
{
    protected $primaryKey = 'training_log_id';

    protected $fillable = ['athlete_id', 'plan_exercise_id', 'completed_date', 'is_completed', 'actual_weight', 'notes'];

    protected $casts = [
        'completed_date' => 'date:Y-m-d',
        'is_completed' => 'boolean',
        'actual_weight' => 'decimal:2',
    ];

    public function planExercise(): BelongsTo
    {
        return $this->belongsTo(TrainingPlanExercise::class, 'plan_exercise_id', 'plan_exercise_id');
    }
}
