<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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

    public function toApiArray(): array
    {
        return [
            'status' => $this->status,
            'position' => $this->status === 'waiting'
                ? self::where('slot_id', $this->slot_id)->where('status', 'waiting')->where('waitlist_id', '<=', $this->waitlist_id)->count()
                : null,
            'offer_expires_at' => $this->offer_expires_at?->toIso8601String(),
        ];
    }
}
