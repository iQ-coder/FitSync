<?php

namespace App\Models;

use App\Support\Muscles;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WorkoutSession extends Model
{
    protected $primaryKey = 'session_id';

    protected $fillable = [
        'athlete_id', 'training_plan_id', 'title', 'routine_id', 'session_date', 'started_at', 'finished_at',
        'duration_minutes', 'duration_seconds', 'volume_kg', 'sets_count', 'records_count', 'status', 'notes',
    ];

    protected $casts = [
        'session_date' => 'date:Y-m-d',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
        'duration_minutes' => 'integer',
        'duration_seconds' => 'integer',
        'volume_kg' => 'float',
        'sets_count' => 'integer',
        'records_count' => 'integer',
    ];

    public function plan(): BelongsTo
    {
        return $this->belongsTo(TrainingPlan::class, 'training_plan_id', 'training_plan_id');
    }

    public function exercises(): HasMany
    {
        return $this->hasMany(WorkoutExercise::class, 'session_id', 'session_id')->orderBy('sort_order');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(WorkoutComment::class, 'session_id', 'session_id')->orderBy('comment_id');
    }

    public function commentList(): array
    {
        return $this->comments->map(fn (WorkoutComment $c) => $c->toApiArray())->values()->all();
    }

    /** Short form for the history list. */
    public function toSummaryArray(): array
    {
        return [
            'session_id' => $this->session_id,
            'title' => $this->title,
            'session_date' => $this->session_date?->toDateString(),
            'started_at' => $this->started_at?->toIso8601String(),
            'finished_at' => $this->finished_at?->toIso8601String(),
            // Older entries were logged in minutes only.
            'duration_seconds' => $this->duration_seconds ?? $this->duration_minutes * 60,
            'volume_kg' => $this->volume_kg,
            'sets_count' => $this->sets_count,
            'records_count' => $this->records_count,
            'status' => $this->status,
            'notes' => $this->notes,
            'plan_title' => $this->plan?->title,
            'routine_id' => $this->routine_id,
            'exercises' => $this->exercises->map(fn (WorkoutExercise $e) => [
                'exercise_id' => $e->exercise_id,
                'name' => $e->exercise_name,
                'sets_count' => $e->sets->count(),
            ])->values(),
        ];
    }

    public function toDetailArray(): array
    {
        return array_merge($this->toSummaryArray(), [
            'exercises' => $this->exercises->map(fn (WorkoutExercise $e) => $e->toApiArray())->values(),
            'muscles' => Muscles::tally($this->exercises->map(fn (WorkoutExercise $e) => [
                'name' => $e->exercise_name,
                'group' => $e->exercise?->muscle_group,
                'sets' => $e->sets->where('set_type', '!=', 'warmup')->count(),
            ])),
        ]);
    }
}
