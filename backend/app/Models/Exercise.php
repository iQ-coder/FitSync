<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Exercise extends Model
{
    protected $primaryKey = 'exercise_id';

    protected $fillable = [
        'name', 'muscle_group', 'equipment', 'tracking', 'difficulty', 'instructions', 'video_url', 'created_by_trainer_id',
    ];
}
