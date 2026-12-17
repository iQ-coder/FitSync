<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Gym extends Model
{
    protected $primaryKey = 'gym_id';

    protected $fillable = [
        'gym_owner_id', 'name', 'description', 'location', 'latitude', 'longitude', 'capacity',
        'session_price', 'monthly_price', 'vip_monthly_price', 'opening_hours', 'is_active',
    ];

    protected $casts = [
        'capacity' => 'integer',
        'session_price' => 'decimal:2',
        'monthly_price' => 'decimal:2',
        'vip_monthly_price' => 'decimal:2',
        'is_active' => 'boolean',
        'latitude' => 'float',
        'longitude' => 'float',
    ];

    /** Price of a whole membership, or null when the gym does not sell it. */
    public function membershipPrice(string $type, string $tier = 'standard'): ?float
    {
        $monthly = $tier === 'vip' ? $this->vip_monthly_price : $this->monthly_price;

        return $monthly === null ? null : round((float) $monthly * (int) config('fitsync.membership_months')[$type], 2);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(GymOwner::class, 'gym_owner_id', 'gym_owner_id');
    }

    public function trainers(): BelongsToMany
    {
        return $this->belongsToMany(Trainer::class, 'gym_trainers', 'gym_id', 'trainer_id')
            ->withPivot(['hire_date', 'employment_type', 'status'])
            ->withTimestamps();
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(GymMembership::class, 'gym_id', 'gym_id');
    }

    public function equipment(): HasMany
    {
        return $this->hasMany(Equipment::class, 'gym_id', 'gym_id');
    }

    public function slots(): HasMany
    {
        return $this->hasMany(AvailabilitySlot::class, 'gym_id', 'gym_id');
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'gym_id', 'gym_id');
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(GymAttendance::class, 'gym_id', 'gym_id');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class, 'gym_id', 'gym_id');
    }

    public function toDirectoryArray(): array
    {
        $avg = $this->reviews_avg_rating ?? $this->reviews()->avg('rating');

        return [
            'type' => 'gym',
            'id' => $this->gym_id,
            'gym_id' => $this->gym_id,
            'owner_user_id' => $this->owner?->user_id,
            'name' => $this->name,
            'description' => $this->description,
            'location' => $this->location,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'capacity' => $this->capacity,
            'session_price' => (float) $this->session_price,
            'monthly_price' => (float) $this->monthly_price,
            'vip_monthly_price' => $this->vip_monthly_price === null ? null : (float) $this->vip_monthly_price,
            'opening_hours' => $this->opening_hours,
            'is_active' => $this->is_active,
            'rating' => $avg === null ? null : round((float) $avg, 1),
            'reviews_count' => (int) ($this->reviews_count ?? $this->reviews()->count()),
        ];
    }
}
