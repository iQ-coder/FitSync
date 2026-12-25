<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Athlete extends Model
{
    protected $primaryKey = 'athlete_id';

    protected $fillable = [
        'user_id',
        'date_of_birth',
        'gender',
        'fitness_goals',
        'medical_conditions',
        'location',
    ];

    protected $casts = [
        'date_of_birth' => 'date:Y-m-d',
        // Sensitive health data: AES-256 encrypted at rest with the APP_KEY.
        'medical_conditions' => 'encrypted',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    public function nutritionPlans(): HasMany
    {
        return $this->hasMany(NutritionPlan::class, 'athlete_id', 'athlete_id');
    }

    public function mealLogs(): HasMany
    {
        return $this->hasMany(MealLog::class, 'athlete_id', 'athlete_id');
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'athlete_id', 'athlete_id');
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(GymMembership::class, 'athlete_id', 'athlete_id');
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(GymAttendance::class, 'athlete_id', 'athlete_id');
    }

    public function trainingPlans(): HasMany
    {
        return $this->hasMany(TrainingPlan::class, 'athlete_id', 'athlete_id');
    }

    public function trainingLogs(): HasMany
    {
        return $this->hasMany(TrainingLog::class, 'athlete_id', 'athlete_id');
    }

    public function routines(): HasMany
    {
        return $this->hasMany(Routine::class, 'athlete_id', 'athlete_id');
    }

    public function workoutSessions(): HasMany
    {
        return $this->hasMany(WorkoutSession::class, 'athlete_id', 'athlete_id');
    }

    public function waterLogs(): HasMany
    {
        return $this->hasMany(WaterLog::class, 'athlete_id', 'athlete_id');
    }

    public function weeklyGoals(): HasMany
    {
        return $this->hasMany(WeeklyGoal::class, 'athlete_id', 'athlete_id');
    }

    public function supplementScans(): HasMany
    {
        return $this->hasMany(SupplementScan::class, 'athlete_id', 'athlete_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'athlete_id', 'athlete_id');
    }

    public function trainers(): BelongsToMany
    {
        return $this->belongsToMany(Trainer::class, 'athlete_trainers', 'athlete_id', 'trainer_id')
            ->withPivot(['start_date', 'status', 'notes'])
            ->withTimestamps();
    }

    public function nutritionists(): BelongsToMany
    {
        return $this->belongsToMany(Nutritionist::class, 'athlete_nutritionists', 'athlete_id', 'nutritionist_id')
            ->withPivot(['start_date', 'status', 'notes'])
            ->withTimestamps();
    }

    // Progress API relationships
    public function progressWeights(): HasMany
    {
        return $this->hasMany(ProgressWeight::class, 'athlete_id', 'athlete_id');
    }

    public function progressGoal(): HasOne
    {
        return $this->hasOne(ProgressGoal::class, 'athlete_id', 'athlete_id');
    }

    public function progressMeasurements(): HasMany
    {
        return $this->hasMany(ProgressMeasurement::class, 'athlete_id', 'athlete_id');
    }

    public function progressPhotos(): HasMany
    {
        return $this->hasMany(ProgressPhoto::class, 'athlete_id', 'athlete_id');
    }

    /** Profile data that providers working with this athlete may see. */
    public function toClientArray(bool $withHealth = false): array
    {
        $data = [
            'athlete_id' => $this->athlete_id,
            'user_id' => $this->user_id,
            'name' => $this->user?->name,
            'photo_url' => $this->user?->photoUrl(),
            'email' => $this->user?->email,
            'gender' => $this->gender,
            'date_of_birth' => $this->date_of_birth?->format('Y-m-d'),
            'age' => $this->date_of_birth?->age,
            'fitness_goals' => $this->fitness_goals,
            'location' => $this->location,
        ];

        if ($withHealth) {
            $data['medical_conditions'] = $this->medical_conditions;
        }

        return $data;
    }
}
