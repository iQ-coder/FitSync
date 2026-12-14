<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Review extends Model
{
    protected $primaryKey = 'review_id';

    protected $fillable = ['athlete_id', 'booking_id', 'trainer_id', 'nutritionist_id', 'gym_id', 'rating', 'comment'];

    protected $casts = ['rating' => 'integer'];

    public function athlete(): BelongsTo
    {
        return $this->belongsTo(Athlete::class, 'athlete_id', 'athlete_id');
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class, 'booking_id', 'booking_id');
    }

    public function toApiArray(): array
    {
        return [
            'review_id' => $this->review_id,
            'rating' => $this->rating,
            'comment' => $this->comment,
            'author' => $this->athlete?->user?->name,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
