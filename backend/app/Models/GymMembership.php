<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GymMembership extends Model
{
    protected $primaryKey = 'membership_id';

    protected $fillable = ['athlete_id', 'gym_id', 'membership_type', 'price', 'start_date', 'end_date', 'status'];

    protected $casts = [
        'price' => 'decimal:2',
        'start_date' => 'date:Y-m-d',
        'end_date' => 'date:Y-m-d',
    ];

    public function athlete(): BelongsTo
    {
        return $this->belongsTo(Athlete::class, 'athlete_id', 'athlete_id');
    }

    public function gym(): BelongsTo
    {
        return $this->belongsTo(Gym::class, 'gym_id', 'gym_id');
    }

    /** Payments for this membership (the first purchase plus every renewal). */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'membership_id', 'membership_id');
    }

    /** Active and covering the given date (platform timezone "today" by default). */
    public function scopeValidOn(Builder $query, ?string $date = null): Builder
    {
        $date ??= now(config('fitsync.timezone'))->toDateString();

        return $query->where('status', 'active')
            ->whereDate('start_date', '<=', $date)
            ->whereDate('end_date', '>=', $date);
    }

    public function toApiArray(): array
    {
        return [
            'membership_id' => $this->membership_id,
            'gym_id' => $this->gym_id,
            'gym_name' => $this->gym?->name,
            'athlete_id' => $this->athlete_id,
            'athlete_name' => $this->athlete?->user?->name,
            'athlete_email' => $this->athlete?->user?->email,
            'membership_type' => $this->membership_type,
            'price' => (float) $this->price,
            'start_date' => $this->start_date?->format('Y-m-d'),
            'end_date' => $this->end_date?->format('Y-m-d'),
            'status' => $this->status,
        ];
    }
}
