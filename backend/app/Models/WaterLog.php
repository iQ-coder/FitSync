<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WaterLog extends Model
{
    public const MAX_ML = 15000;

    protected $primaryKey = 'water_log_id';

    protected $fillable = ['athlete_id', 'date', 'ml'];

    protected $casts = ['ml' => 'integer'];
}
