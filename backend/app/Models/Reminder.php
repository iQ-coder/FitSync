<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Reminder extends Model
{
    protected $primaryKey = 'reminder_id';

    protected $fillable = [
        'user_id', 'training_plan_id', 'supplement_id', 'nutrition_plan_id', 'title', 'reminder_type',
        'remind_time', 'recurrence', 'remind_date', 'day_of_week', 'is_active', 'last_sent_at',
    ];

    protected $casts = [
        'remind_date' => 'date:Y-m-d',
        'day_of_week' => 'integer',
        'is_active' => 'boolean',
        'last_sent_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    public function nutritionPlan(): BelongsTo
    {
        return $this->belongsTo(NutritionPlan::class, 'nutrition_plan_id', 'nutrition_plan_id');
    }

    public function trainingPlan(): BelongsTo
    {
        return $this->belongsTo(TrainingPlan::class, 'training_plan_id', 'training_plan_id');
    }

    /** Reminders tied to a plan stop when the plan is replaced, archived or over. */
    public function planIsRunning(string $today): bool
    {
        if ($this->nutrition_plan_id) {
            $plan = $this->nutritionPlan;

            if (! $plan || ! $plan->is_active || $plan->end_date?->format('Y-m-d') < $today) {
                return false;
            }
        }

        if ($this->training_plan_id) {
            $plan = $this->trainingPlan;

            if (! $plan || $plan->status !== 'active' || $plan->end_date?->format('Y-m-d') < $today) {
                return false;
            }
        }

        return true;
    }

    public function toApiArray(): array
    {
        return [
            'reminder_id' => $this->reminder_id,
            'title' => $this->title,
            'reminder_type' => $this->reminder_type,
            'remind_time' => substr((string) $this->remind_time, 0, 5),
            'recurrence' => $this->recurrence,
            'remind_date' => $this->remind_date?->format('Y-m-d'),
            'day_of_week' => $this->day_of_week,
            'is_active' => $this->is_active,
            'training_plan_id' => $this->training_plan_id,
            'supplement_id' => $this->supplement_id,
            'nutrition_plan_id' => $this->nutrition_plan_id,
            'last_sent_at' => $this->last_sent_at?->toIso8601String(),
        ];
    }
}
