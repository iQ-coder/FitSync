<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

class WaitlistEntry extends Model
{
    public const OPEN_STATUSES = ['waiting', 'offered'];

    protected $table = 'slot_waitlist';

    protected $primaryKey = 'waitlist_id';

    protected $fillable = ['slot_id', 'athlete_id', 'status', 'offer_expires_at'];

    protected $casts = ['offer_expires_at' => 'datetime'];

    public function slot(): BelongsTo
    {
        return $this->belongsTo(AvailabilitySlot::class, 'slot_id', 'slot_id');
    }

    public function athlete(): BelongsTo
    {
        return $this->belongsTo(Athlete::class, 'athlete_id', 'athlete_id');
    }

    /** Still in the queue, or holding an offered seat. */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', self::OPEN_STATUSES);
    }

    /** Everybody waiting, in the order the seats are offered: VIP members of the gym first. */
    public static function queue(AvailabilitySlot $slot): Collection
    {
        return self::where('slot_id', $slot->slot_id)->where('status', 'waiting')->orderBy('waitlist_id')
            ->with(['athlete.user', 'athlete.memberships'])->get()
            ->sortBy(fn (self $e) => $slot->membershipOf($e->athlete)?->tier === 'vip' ? 0 : 1)
            ->values();
    }

    public function toApiArray(): array
    {
        return [
            'status' => $this->status,
            'position' => $this->status === 'waiting'
                ? self::queue($this->slot)->search(fn (self $e) => $e->waitlist_id === $this->waitlist_id) + 1
                : null,
            'offer_expires_at' => $this->offer_expires_at?->toIso8601String(),
        ];
    }
}
