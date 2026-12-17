<?php

namespace App\Models;

use App\Models\Concerns\IsCertifiableProvider;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class Trainer extends Model
{
    use IsCertifiableProvider;

    protected $primaryKey = 'trainer_id';

    protected $fillable = [
        'user_id',
        'specialization',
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

    public function slots(): HasMany
    {
        return $this->hasMany(AvailabilitySlot::class, 'trainer_id', 'trainer_id');
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'trainer_id', 'trainer_id');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class, 'trainer_id', 'trainer_id');
    }

    public function trainingPlans(): HasMany
    {
        return $this->hasMany(TrainingPlan::class, 'trainer_id', 'trainer_id');
    }

    public function verificationRequests(): HasMany
    {
        return $this->hasMany(VerificationRequest::class, 'trainer_id', 'trainer_id');
    }

    public function athletes(): BelongsToMany
    {
        return $this->belongsToMany(Athlete::class, 'athlete_trainers', 'trainer_id', 'athlete_id')
            ->withPivot(['start_date', 'status', 'notes'])
            ->withTimestamps();
    }

    /** An athlete who shares their data with this trainer; anyone else is refused. */
    public function trainee(string $athleteId): Athlete
    {
        return $this->athletes()->wherePivot('status', 'active')->with(['user', 'progressGoal'])->where('athletes.athlete_id', $athleteId)->first()
            ?? throw ValidationException::withMessages(['athlete_id' => ['This athlete is not one of your trainees.']]);
    }

    public function gyms(): BelongsToMany
    {
        return $this->belongsToMany(Gym::class, 'gym_trainers', 'trainer_id', 'gym_id')
            ->withPivot(['hire_date', 'employment_type', 'status'])
            ->withTimestamps();
    }

    public function specialtyLabel(): ?string
    {
        return $this->specialization;
    }
}
