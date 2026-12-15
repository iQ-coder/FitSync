<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkoutSet extends Model
{
    protected $primaryKey = 'set_id';

    public const TYPES = ['normal', 'warmup', 'drop', 'failure'];

    protected $fillable = [
        'workout_exercise_id', 'sort_order', 'set_type', 'weight_kg', 'reps',
        'duration_seconds', 'distance_km', 'rpe', 'is_record',
    ];

    protected $casts = [
        'weight_kg' => 'float',
        'reps' => 'integer',
        'duration_seconds' => 'integer',
        'distance_km' => 'float',
        'rpe' => 'float',
        'is_record' => 'boolean',
    ];

    public function workoutExercise(): BelongsTo
    {
        return $this->belongsTo(WorkoutExercise::class, 'workout_exercise_id', 'workout_exercise_id');
    }

    public function toApiArray(): array
    {
        return [
            'set_id' => $this->set_id,
            'set_type' => $this->set_type,
            'weight_kg' => $this->weight_kg,
            'reps' => $this->reps,
            'duration_seconds' => $this->duration_seconds,
            'distance_km' => $this->distance_km,
            'rpe' => $this->rpe,
            'is_record' => $this->is_record,
        ];
    }
}
