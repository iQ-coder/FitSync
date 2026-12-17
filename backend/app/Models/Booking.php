<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\URL;

class Booking extends Model
{
    public const ACTIVE_STATUSES = ['pending', 'confirmed'];

    protected $primaryKey = 'booking_id';

    protected $fillable = [
        'athlete_id', 'slot_id', 'trainer_id', 'nutritionist_id', 'gym_id',
        'session_type', 'session_mode', 'scheduled_at', 'ends_at', 'price',
        'meeting_link', 'fallback_to_chat', 'started_at', 'status', 'cancel_reason',
        'reminded_day_at', 'reminded_hour_at',
    ];

    protected $casts = [
        'scheduled_at' => 'datetime',
        'ends_at' => 'datetime',
        'started_at' => 'datetime',
        'reminded_day_at' => 'datetime',
        'reminded_hour_at' => 'datetime',
        'price' => 'decimal:2',
        'fallback_to_chat' => 'boolean',
    ];

    public function athlete(): BelongsTo
    {
        return $this->belongsTo(Athlete::class, 'athlete_id', 'athlete_id');
    }

    public function slot(): BelongsTo
    {
        return $this->belongsTo(AvailabilitySlot::class, 'slot_id', 'slot_id');
    }

    public function trainer(): BelongsTo
    {
        return $this->belongsTo(Trainer::class, 'trainer_id', 'trainer_id');
    }

    public function nutritionist(): BelongsTo
    {
        return $this->belongsTo(Nutritionist::class, 'nutritionist_id', 'nutritionist_id');
    }

    public function gym(): BelongsTo
    {
        return $this->belongsTo(Gym::class, 'gym_id', 'gym_id');
    }

    public function payment(): HasOne
    {
        return $this->hasOne(Payment::class, 'booking_id', 'booking_id');
    }

    public function review(): HasOne
    {
        return $this->hasOne(Review::class, 'booking_id', 'booking_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereIn('status', self::ACTIVE_STATUSES);
    }

    /** Bookings that belong to the given provider user. */
    public function scopeForProvider(Builder $query, User $user): Builder
    {
        return match ($user->role) {
            User::ROLE_TRAINER => $query->where('trainer_id', $user->trainer?->trainer_id ?? 0),
            User::ROLE_NUTRITIONIST => $query->where('nutritionist_id', $user->nutritionist?->nutritionist_id ?? 0),
            User::ROLE_GYM_OWNER => $query->whereIn(
                'gym_id',
                Gym::where('gym_owner_id', $user->gymOwner?->gym_owner_id ?? 0)->select('gym_id')
            ),
            default => $query->whereRaw('1 = 0'),
        };
    }

    public function providerUser(): ?User
    {
        return match (true) {
            $this->trainer_id !== null => $this->trainer?->user,
            $this->nutritionist_id !== null => $this->nutritionist?->user,
            default => $this->gym?->owner?->user,
        };
    }

    public function providerName(): ?string
    {
        return match (true) {
            $this->trainer_id !== null => $this->trainer?->user?->name,
            $this->nutritionist_id !== null => $this->nutritionist?->user?->name,
            default => $this->gym?->name,
        };
    }

    public function displayName(): string
    {
        return $this->slot?->title ? "{$this->slot->title} ({$this->providerName()})" : 'Session with '.$this->providerName();
    }

    /**
     * Signed link to the calendar file, or null when there is nothing left to plan. It works without
     * signing in, because the phone's calendar opens it outside the app.
     */
    public function calendarUrl(): ?string
    {
        return $this->status === 'confirmed' && $this->scheduled_at?->isFuture()
            ? URL::temporarySignedRoute('bookings.calendar', $this->ends_at, ['id' => $this->booking_id], absolute: false)
            : null;
    }

    public function isAthlete(User $user): bool
    {
        return $this->athlete?->user_id === $user->id;
    }

    public function isProvider(User $user): bool
    {
        return $this->providerUser()?->id === $user->id;
    }

    public function isParticipant(User $user): bool
    {
        return $this->isAthlete($user) || $this->isProvider($user);
    }

    public function hasEnded(): bool
    {
        return $this->ends_at !== null && $this->ends_at->isPast();
    }

    public function canBeReviewed(): bool
    {
        return in_array($this->status, ['confirmed', 'completed'], true)
            && $this->hasEnded()
            && ! $this->review()->exists();
    }

    public function toApiArray(): array
    {
        $payment = $this->payment;

        return [
            'booking_id' => $this->booking_id,
            'slot_id' => $this->slot_id,
            'session_type' => $this->session_type,
            'session_mode' => $this->session_mode,
            'class_title' => $this->slot?->title,
            'room' => $this->slot?->room,
            'what_to_bring' => $this->slot?->what_to_bring,
            'scheduled_at' => $this->scheduled_at?->toIso8601String(),
            'ends_at' => $this->ends_at?->toIso8601String(),
            'price' => (float) $this->price,
            'status' => $this->status,
            'cancel_reason' => $this->cancel_reason,
            'meeting_link' => $this->meeting_link,
            'fallback_to_chat' => $this->fallback_to_chat,
            'started_at' => $this->started_at?->toIso8601String(),
            'trainer_id' => $this->trainer_id,
            'nutritionist_id' => $this->nutritionist_id,
            'gym_id' => $this->gym_id,
            'provider_name' => $this->providerName(),
            'provider_user_id' => $this->providerUser()?->id,
            'athlete' => [
                'athlete_id' => $this->athlete_id,
                'user_id' => $this->athlete?->user_id,
                'name' => $this->athlete?->user?->name,
            ],
            'payment' => $payment ? [
                'payment_id' => $payment->payment_id,
                'method' => $payment->method,
                'status' => $payment->status,
                'amount' => (float) $payment->amount,
                'invoice_number' => $payment->invoice?->invoice_number,
            ] : null,
            'calendar_url' => $this->calendarUrl(),
            'has_review' => $this->review()->exists(),
            'can_review' => $this->canBeReviewed(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
