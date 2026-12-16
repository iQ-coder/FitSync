<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WeeklyGoal extends Model
{
    protected $primaryKey = 'weekly_goal_id';

    protected $fillable = ['athlete_id', 'from_week', 'days'];

    protected $casts = ['days' => 'integer'];
}
