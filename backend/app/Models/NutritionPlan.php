<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class NutritionPlan extends Model
{
    protected $primaryKey = 'nutrition_plan_id';

    protected $fillable = [
        'athlete_id',
        'nutritionist_id',
        'title',
        'description',
        'daily_calories_target',
        'macros_target',
        'price',
        'plan_duration_type',
        'start_date',
        'end_date',
        'is_active',
    ];

    protected $casts = [
        'daily_calories_target' => 'decimal:2',
        'macros_target' => 'array',
        'price' => 'decimal:2',
        'start_date' => 'date:Y-m-d',
        'end_date' => 'date:Y-m-d',
        'is_active' => 'boolean',
    ];

    public function athlete(): BelongsTo
    {
        return $this->belongsTo(Athlete::class, 'athlete_id', 'athlete_id');
    }

    public function nutritionist(): BelongsTo
    {
        return $this->belongsTo(Nutritionist::class, 'nutritionist_id', 'nutritionist_id');
    }

    public function meals(): HasMany
    {
        return $this->hasMany(Meal::class, 'nutrition_plan_id', 'nutrition_plan_id');
    }

    public function supplements(): BelongsToMany
    {
        return $this->belongsToMany(Supplement::class, 'nutrition_plan_supplements', 'nutrition_plan_id', 'supplement_id')
            ->withPivot(['dosage', 'frequency', 'timing'])
            ->withTimestamps();
    }
}
