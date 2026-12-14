<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Meal extends Model
{
    protected $primaryKey = 'meal_id';

    protected $fillable = [
        'nutrition_plan_id',
        'name',
        'meal_type',
        'description',
        'calories',
        'protein_g',
        'carbs_g',
        'fats_g',
        'scheduled_time',
    ];

    protected $casts = [
        'calories' => 'decimal:2',
        'protein_g' => 'decimal:2',
        'carbs_g' => 'decimal:2',
        'fats_g' => 'decimal:2',
    ];

    public function nutritionPlan(): BelongsTo
    {
        return $this->belongsTo(
            NutritionPlan::class,
            'nutrition_plan_id',
            'nutrition_plan_id'
        );
    }
}
