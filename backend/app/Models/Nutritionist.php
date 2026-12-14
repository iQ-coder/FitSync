<?php

namespace App\Models;

use App\Models\Concerns\IsCertifiableProvider;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Nutritionist extends Model
{
    use IsCertifiableProvider;

    protected $primaryKey = 'nutritionist_id';

    protected $fillable = [
        'user_id',
        'specialty',
        'location',
        'session_price',
        'experience_years',
        'bio',
    ];

    protected $casts = [
        'session_price' => 'decimal:2',
        'experience_years' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    public function nutritionPlans(): HasMany
    {
        return $this->hasMany(NutritionPlan::class, 'nutritionist_id', 'nutritionist_id');
    }

    public function slots(): HasMany
    {
        return $this->hasMany(AvailabilitySlot::class, 'nutritionist_id', 'nutritionist_id');
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'nutritionist_id', 'nutritionist_id');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class, 'nutritionist_id', 'nutritionist_id');
    }

    public function verificationRequests(): HasMany
    {
        return $this->hasMany(VerificationRequest::class, 'nutritionist_id', 'nutritionist_id');
    }

    public function athletes(): BelongsToMany
    {
        return $this->belongsToMany(Athlete::class, 'athlete_nutritionists', 'nutritionist_id', 'athlete_id')
            ->withPivot(['start_date', 'status', 'notes'])
            ->withTimestamps();
    }

    public function specialtyLabel(): ?string
    {
        return $this->specialty;
    }
}
