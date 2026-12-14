<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TrainingPlan extends Model
{
    protected $primaryKey = 'training_plan_id';

    protected $fillable = [
        'athlete_id', 'trainer_id', 'title', 'description', 'duration_weeks',
        'difficulty', 'status', 'start_date', 'end_date',
    ];

    protected $casts = [
        'duration_weeks' => 'integer',
        'start_date' => 'date:Y-m-d',
        'end_date' => 'date:Y-m-d',
    ];

    public function athlete(): BelongsTo
    {
        return $this->belongsTo(Athlete::class, 'athlete_id', 'athlete_id');
    }

    public function trainer(): BelongsTo
    {
        return $this->belongsTo(Trainer::class, 'trainer_id', 'trainer_id');
    }

    public function exercises(): HasMany
    {
        return $this->hasMany(TrainingPlanExercise::class, 'training_plan_id', 'training_plan_id')
            ->orderBy('day_of_week')
            ->orderBy('sort_order');
    }

    public function toApiArray(): array
    {
        return [
            'training_plan_id' => $this->training_plan_id,
            'athlete_id' => $this->athlete_id,
            'athlete_name' => $this->athlete?->user?->name,
            'trainer_id' => $this->trainer_id,
            'trainer_name' => $this->trainer?->user?->name,
            'title' => $this->title,
            'description' => $this->description,
            'duration_weeks' => $this->duration_weeks,
            'difficulty' => $this->difficulty,
            'status' => $this->status,
            'start_date' => $this->start_date?->format('Y-m-d'),
            'end_date' => $this->end_date?->format('Y-m-d'),
            'exercises' => $this->exercises->map(fn (TrainingPlanExercise $e) => $e->toApiArray())->values(),
        ];
    }
}
