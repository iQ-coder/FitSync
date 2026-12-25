<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;

class Booking extends Model
{
    public const ACTIVE_STATUSES = ['pending', 'confirmed'];

    /** Attendance can be marked or corrected until this many days after the session. */
    public const ATTENDANCE_DAYS = 14;

    protected $primaryKey = 'booking_id';

    protected $fillable = [
        'athlete_id', 'slot_id', 'trainer_id', 'nutritionist_id', 'gym_id',
        'session_type', 'session_mode', 'scheduled_at', 'ends_at', 'price', 'price_type',
        'meeting_link', 'fallback_to_chat', 'started_at', 'status', 'cancel_reason',
        'reminded_day_at', 'reminded_hour_at', 'moved_at',
        'attendance', 'attendance_marked_at', 'checked_in_at',
    ];

    protected $casts = [
        'scheduled_at' => 'datetime',
        'ends_at' => 'datetime',
        'started_at' => 'datetime',
        'reminded_day_at' => 'datetime',
        'reminded_hour_at' => 'datetime',
        'moved_at' => 'datetime',
        'attendance_marked_at' => 'datetime',
        'checked_in_at' => 'datetime',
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

    public function freeCancelUntil(): Carbon
    {
        // The provider changed the time, so the athlete can still say no to the new one.
        return $this->moved_at
            ? $this->scheduled_at->copy()
            : $this->scheduled_at->copy()->subHours(config('fitsync.cancellation.free_hours'));
    }

    /** What goes back to the card if the booking is cancelled now. Cash is settled between the two people. */
    public function refundAmount(bool $byAthlete): float
    {
        $payment = $this->payment;

        if ($payment?->status !== 'paid' || $payment->method !== 'card') {
            return 0.0;
        }

        $percent = $byAthlete && now()->gt($this->freeCancelUntil()) ? config('fitsync.cancellation.late_refund_percent') : 100;

        return round($payment->amount * $percent / 100, 2);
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

    public function canMarkAttendance(): bool
    {
        return in_array($this->status, ['confirmed', 'completed'], true)
            && $this->scheduled_at->isPast()
            && $this->ends_at->gte(now()->subDays(self::ATTENDANCE_DAYS));
    }

    /** The athlete can show their QR code to the trainer or at the gym. */
    public function canCheckIn(): bool
    {
        return $this->status === 'confirmed'
            && $this->session_mode === 'in_person'
            && ($this->trainer_id !== null || $this->gym_id !== null)
            && $this->attendance !== 'attended'
            && ! $this->hasEnded();
    }

    public function canBeReviewed(): bool
    {
        return in_array($this->status, ['confirmed', 'completed'], true)
            && $this->attendance !== 'missed'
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
            'price_type' => $this->price_type,
            'status' => $this->status,
            'cancel_reason' => $this->cancel_reason,
            'attendance' => $this->attendance,
            'can_check_in' => $this->canCheckIn(),
            'can_mark_attendance' => $this->canMarkAttendance(),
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
                'refunded_amount' => (float) $payment->refunded_amount,
                'invoice_number' => $payment->invoice?->invoice_number,
            ] : null,
            // Only for a paid card booking that can still be cancelled.
            'cancellation' => $payment && $payment->method === 'card' && $payment->status === 'paid' && $payment->amount > 0
                && in_array($this->status, self::ACTIVE_STATUSES, true) && $this->scheduled_at->isFuture() ? [
                    'free_until' => $this->freeCancelUntil()->toIso8601String(),
                    'free_hours' => config('fitsync.cancellation.free_hours'),
                    'refund_now' => $this->refundAmount(byAthlete: true),
                    'moved' => $this->moved_at !== null,
                ] : null,
            'calendar_url' => $this->calendarUrl(),
            'has_review' => $this->review()->exists(),
            'can_review' => $this->canBeReviewed(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
