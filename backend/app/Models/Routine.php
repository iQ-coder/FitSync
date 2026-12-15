<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A saved workout template the athlete can start again and again. */
class Routine extends Model
{
    protected $primaryKey = 'routine_id';

    protected $fillable = ['athlete_id', 'title', 'notes'];

    public function athlete(): BelongsTo
    {
        return $this->belongsTo(Athlete::class, 'athlete_id', 'athlete_id');
    }

    public function exercises(): HasMany
    {
        return $this->hasMany(RoutineExercise::class, 'routine_id', 'routine_id')->orderBy('sort_order');
    }

    public function toApiArray(): array
    {
        return [
            'routine_id' => $this->routine_id,
            'title' => $this->title,
            'notes' => $this->notes,
            'updated_at' => $this->updated_at?->toIso8601String(),
            'exercises' => $this->exercises->map(fn (RoutineExercise $e) => [
                'routine_exercise_id' => $e->routine_exercise_id,
                'exercise_id' => $e->exercise_id,
                'name' => $e->exercise?->name,
                'muscle_group' => $e->exercise?->muscle_group,
                'equipment' => $e->exercise?->equipment,
                'tracking' => $e->exercise?->tracking ?? 'weight_reps',
                'rest_seconds' => $e->rest_seconds,
                'superset_group' => $e->superset_group,
                'notes' => $e->notes,
                'sets' => $e->sets,
            ])->values(),
        ];
    }
}
