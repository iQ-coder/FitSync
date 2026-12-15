<?php

namespace App\Models;

use App\Support\Muscles;
use Illuminate\Database\Eloquent\Model;

class Exercise extends Model
{
    protected $primaryKey = 'exercise_id';

    protected $fillable = [
        'name', 'muscle_group', 'equipment', 'tracking', 'difficulty', 'instructions', 'video_url', 'created_by_trainer_id',
    ];

    protected $appends = ['muscles'];

    /** [main muscles, helper muscles] */
    public function getMusclesAttribute(): array
    {
        return Muscles::of((string) $this->name, $this->muscle_group);
    }
}
