<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TrainingPlanExercise extends Model
{
    protected $primaryKey = 'plan_exercise_id';

    protected $fillable = [
        'training_plan_id', 'exercise_id', 'day_of_week', 'sets', 'reps',
        'rest_seconds', 'target_weight', 'video_url', 'notes', 'sort_order',
    ];

    protected $casts = [
        'day_of_week' => 'integer',
        'sets' => 'integer',
        'reps' => 'integer',
        'rest_seconds' => 'integer',
        'target_weight' => 'decimal:2',
        'sort_order' => 'integer',
    ];

    public function plan(): BelongsTo
    {
        return $this->belongsTo(TrainingPlan::class, 'training_plan_id', 'training_plan_id');
    }

    public function exercise(): BelongsTo
    {
        return $this->belongsTo(Exercise::class, 'exercise_id', 'exercise_id');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(TrainingLog::class, 'plan_exercise_id', 'plan_exercise_id');
    }

    public function toApiArray(): array
    {
        return [
            'plan_exercise_id' => $this->plan_exercise_id,
            'exercise_id' => $this->exercise_id,
            'name' => $this->exercise?->name,
            'muscle_group' => $this->exercise?->muscle_group,
            'equipment' => $this->exercise?->equipment,
            'tracking' => $this->exercise?->tracking ?? 'weight_reps',
            'instructions' => $this->exercise?->instructions,
            'day_of_week' => $this->day_of_week,
            'sets' => $this->sets,
            'reps' => $this->reps,
            'rest_seconds' => $this->rest_seconds,
            'target_weight' => $this->target_weight === null ? null : (float) $this->target_weight,
            'video_url' => $this->video_url ?? $this->exercise?->video_url,
            'notes' => $this->notes,
        ];
    }
}
