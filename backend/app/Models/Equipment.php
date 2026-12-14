<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Equipment extends Model
{
    protected $table = 'equipment';

    protected $primaryKey = 'equipment_id';

    protected $fillable = ['gym_id', 'name', 'type', 'status'];

    public function gym(): BelongsTo
    {
        return $this->belongsTo(Gym::class, 'gym_id', 'gym_id');
    }

    public function maintenance(): HasMany
    {
        return $this->hasMany(MaintenanceSchedule::class, 'equipment_id', 'equipment_id')
            ->orderBy('scheduled_date');
    }
}
