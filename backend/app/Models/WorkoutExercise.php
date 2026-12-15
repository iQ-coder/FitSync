<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One exercise inside a logged workout. */
class WorkoutExercise extends Model
{
    protected $primaryKey = 'workout_exercise_id';

    protected $fillable = [
        'session_id', 'exercise_id', 'exercise_name', 'tracking', 'plan_exercise_id',
        'sort_order', 'rest_seconds', 'superset_group', 'notes',
    ];

    protected $casts = [
        'rest_seconds' => 'integer',
        'superset_group' => 'integer',
    ];

    public function session(): BelongsTo
    {
        return $this->belongsTo(WorkoutSession::class, 'session_id', 'session_id');
    }

    public function exercise(): BelongsTo
    {
        return $this->belongsTo(Exercise::class, 'exercise_id', 'exercise_id');
    }

    public function sets(): HasMany
    {
        return $this->hasMany(WorkoutSet::class, 'workout_exercise_id', 'workout_exercise_id')->orderBy('sort_order');
    }

    public function toApiArray(): array
    {
        return [
            'workout_exercise_id' => $this->workout_exercise_id,
            'exercise_id' => $this->exercise_id,
            'name' => $this->exercise_name,
            'muscle_group' => $this->exercise?->muscle_group,
            'equipment' => $this->exercise?->equipment,
            'tracking' => $this->tracking,
            'rest_seconds' => $this->rest_seconds,
            'superset_group' => $this->superset_group,
            'notes' => $this->notes,
            'sets' => $this->sets->map(fn (WorkoutSet $s) => $s->toApiArray())->values(),
        ];
    }
}
