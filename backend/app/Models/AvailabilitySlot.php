<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AvailabilitySlot extends Model
{
    protected $primaryKey = 'slot_id';

    protected $fillable = [
        'trainer_id', 'nutritionist_id', 'gym_id', 'start_time', 'end_time',
        'session_mode', 'capacity', 'booked_count', 'price', 'status',
        'title', 'class_type', 'level', 'description', 'room', 'what_to_bring', 'coach_trainer_id',
    ];

    public const CLASS_TYPES = ['yoga', 'pilates', 'hiit', 'spinning', 'strength', 'boxing', 'dance', 'stretching', 'other'];

    public const LEVELS = ['all', 'beginner', 'intermediate', 'advanced'];

    protected $casts = [
        'start_time' => 'datetime',
        'end_time' => 'datetime',
        'capacity' => 'integer',
        'booked_count' => 'integer',
        'price' => 'decimal:2',
    ];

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

    /** The trainer who teaches a gym's class. */
    public function coach(): BelongsTo
    {
        return $this->belongsTo(Trainer::class, 'coach_trainer_id', 'trainer_id');
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'slot_id', 'slot_id');
    }

    /** Open, in the future and with at least one free seat. */
    public function scopeBookable(Builder $query): Builder
    {
        return $query->where('status', 'open')
            ->where('start_time', '>', now())
            ->whereColumn('booked_count', '<', 'capacity');
    }

    /** Slots owned by the given provider user. */
    public function scopeOwnedBy(Builder $query, User $user): Builder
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

    public function seatsLeft(): int
    {
        return max(0, $this->capacity - $this->booked_count);
    }

    public function sessionType(): string
    {
        return match (true) {
            $this->trainer_id !== null => 'training',
            $this->nutritionist_id !== null => 'consultation',
            default => 'gym_session',
        };
    }

    /** Price of one seat: the slot override or the provider's default. */
    public function effectivePrice(): float
    {
        if ($this->price !== null) {
            return (float) $this->price;
        }

        return (float) match (true) {
            $this->trainer_id !== null => $this->trainer?->session_price,
            $this->nutritionist_id !== null => $this->nutritionist?->session_price,
            default => $this->gym?->session_price,
        };
    }

    /** The user who owns this slot (trainer / nutritionist / gym owner). */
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
        return $this->title ? "{$this->title} ({$this->providerName()})" : 'Session with '.$this->providerName();
    }

    public function waitlist(): HasMany
    {
        return $this->hasMany(WaitlistEntry::class, 'slot_id', 'slot_id');
    }

    public function toApiArray(): array
    {
        return [
            'slot_id' => $this->slot_id,
            'trainer_id' => $this->trainer_id,
            'nutritionist_id' => $this->nutritionist_id,
            'gym_id' => $this->gym_id,
            'session_type' => $this->sessionType(),
            'provider_name' => $this->providerName(),
            'start_time' => $this->start_time?->toIso8601String(),
            'end_time' => $this->end_time?->toIso8601String(),
            'session_mode' => $this->session_mode,
            'capacity' => $this->capacity,
            'booked_count' => $this->booked_count,
            'seats_left' => $this->seatsLeft(),
            'price' => $this->effectivePrice(),
            'status' => $this->status,
            'cancellation' => [
                'free_until' => $this->start_time?->copy()->subHours(config('fitsync.cancellation.free_hours'))->toIso8601String(),
                'free_hours' => config('fitsync.cancellation.free_hours'),
                'late_refund_percent' => config('fitsync.cancellation.late_refund_percent'),
            ],
            'title' => $this->title,
            'class_type' => $this->class_type,
            'level' => $this->level,
            'description' => $this->description,
            'room' => $this->room,
            'what_to_bring' => $this->what_to_bring,
            'coach_trainer_id' => $this->coach_trainer_id,
            'coach_name' => $this->title ? ($this->trainer ?? $this->coach)?->user?->name : null,
            'location' => $this->session_mode === 'online' ? null : ($this->trainer ?? $this->gym)?->location,
        ];
    }
}
