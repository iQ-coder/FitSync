<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GymOwner extends Model
{
    protected $primaryKey = 'gym_owner_id';

    protected $fillable = ['user_id'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    public function gyms(): HasMany
    {
        return $this->hasMany(Gym::class, 'gym_owner_id', 'gym_owner_id');
    }
}
