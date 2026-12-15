<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RoutineExercise extends Model
{
    protected $primaryKey = 'routine_exercise_id';

    protected $fillable = ['routine_id', 'exercise_id', 'sort_order', 'rest_seconds', 'superset_group', 'notes', 'sets'];

    protected $casts = [
        'sets' => 'array',
        'rest_seconds' => 'integer',
        'superset_group' => 'integer',
    ];

    public function exercise(): BelongsTo
    {
        return $this->belongsTo(Exercise::class, 'exercise_id', 'exercise_id');
    }
}
