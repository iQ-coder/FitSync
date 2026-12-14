<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MaintenanceSchedule extends Model
{
    protected $primaryKey = 'maintenance_id';

    protected $fillable = ['equipment_id', 'scheduled_date', 'status', 'notes'];

    protected $casts = ['scheduled_date' => 'date:Y-m-d'];

    public function equipment(): BelongsTo
    {
        return $this->belongsTo(Equipment::class, 'equipment_id', 'equipment_id');
    }
}
