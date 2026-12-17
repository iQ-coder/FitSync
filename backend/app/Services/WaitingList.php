<?php

namespace App\Services;

use App\Models\Athlete;
use App\Models\AvailabilitySlot;
use App\Models\Booking;
use App\Models\WaitlistEntry;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Waiting list for full sessions. When a seat becomes free it is held for the
 * first athlete in line, who then has some time to book it; otherwise it goes
 * to the next one. A held seat stays counted in the slot's booked_count.
 */
class WaitingList
{
    private const HOLD_MINUTES = 120;

    /** Too close to the start to make anybody wait: the seat is simply free again. */
    private const LAST_OFFER_MINUTES = 15;

    /** @return string|null why the athlete cannot join, or null when they did */
    public function join(Athlete $athlete, int $slotId): ?string
    {
        return DB::transaction(function () use ($athlete, $slotId) {
            $slot = $this->lock($slotId);
            $mine = fn ($query) => $query->where('slot_id', $slotId)->where('athlete_id', $athlete->athlete_id);

            $problem = match (true) {
                ! $slot || $slot->status !== 'open' || $slot->start_time->isPast() => 'This session is no longer available.',
                $mine(Booking::active())->exists() => 'You have already booked this session.',
                $mine(WaitlistEntry::open())->exists() => 'You are already on this waiting list.',
                $slot->seatsLeft() > 0 => 'There is a free seat. You can book it now.',
                BookingService::clash($athlete->athlete_id, $slot) !== null => 'You already have a session at that time.',
                default => null,
            };

            if (! $problem) {
                WaitlistEntry::create(['slot_id' => $slotId, 'athlete_id' => $athlete->athlete_id, 'status' => 'waiting']);
            }

            return $problem;
        });
    }

    public function leave(Athlete $athlete, int $slotId): bool
    {
        return DB::transaction(function () use ($athlete, $slotId) {
            $slot = $this->lock($slotId);
            $entry = $slot ? $this->entry($slotId, $athlete->athlete_id) : null;

            if (! $entry) {
                return false;
            }

            $held = $entry->status === 'offered';
            $entry->update(['status' => 'left']);
            if ($held) {
                $this->release($slot);
            }

            return true;
        });
    }

    /** The athlete's place in this queue. Call it with the slot locked when it decides something. */
    public function entry(int $slotId, int $athleteId): ?WaitlistEntry
    {
        return WaitlistEntry::open()->where('slot_id', $slotId)->where('athlete_id', $athleteId)->first();
    }

    /** One taken or held seat is free again. Needs the slot row locked by the caller's transaction. */
    public function release(AvailabilitySlot $slot): void
    {
        if ($slot->booked_count > 0) {
            $slot->decrement('booked_count');
        }
        $this->offerFreeSeats($slot);
    }

    /** Holds every free seat for the athletes in line. Needs the slot row locked by the caller's transaction. */
    public function offerFreeSeats(AvailabilitySlot $slot): void
    {
        $minutesLeft = now()->diffInMinutes($slot->start_time, false);
        if ($slot->status !== 'open' || $minutesLeft < self::LAST_OFFER_MINUTES) {
            return;
        }

        $waiting = WaitlistEntry::where('slot_id', $slot->slot_id)->where('status', 'waiting')->orderBy('waitlist_id')->with('athlete.user')->get();
        // Never hold a seat longer than half of the time that is left.
        $until = now()->addMinutes((int) min(self::HOLD_MINUTES, $minutesLeft / 2));
        $tz = config('fitsync.timezone');

        foreach ($waiting as $entry) {
            if ($slot->seatsLeft() <= 0) {
                return;
            }
            // Somebody who booked something else at that time keeps their place for later.
            if (! $entry->athlete?->user?->is_active || BookingService::clash($entry->athlete_id, $slot)) {
                continue;
            }

            $slot->increment('booked_count');
            $entry->update(['status' => 'offered', 'offer_expires_at' => $until]);
            Notifier::send(
                $entry->athlete->user_id,
                'A seat is free for you',
                "{$slot->displayName()}, {$slot->start_time->timezone($tz)->format('D d M, H:i')}. Book it before {$until->copy()->timezone($tz)->format('H:i')} or it goes to the next person.",
                'booking',
                '/bookings'
            );
        }
    }

    /** Offers nobody took in time: the seat goes to the next in line. */
    public function expireOffers(?int $slotId = null): int
    {
        $due = WaitlistEntry::where('status', 'offered')->where('offer_expires_at', '<=', now())
            ->when($slotId, fn ($q) => $q->where('slot_id', $slotId))
            ->orderBy('waitlist_id')->get(['waitlist_id', 'slot_id']);
        $expired = 0;

        foreach ($due as $row) {
            $expired += DB::transaction(function () use ($row) {
                $slot = $this->lock($row->slot_id);
                $entry = WaitlistEntry::with('athlete')->find($row->waitlist_id);
                if (! $slot || $entry?->status !== 'offered' || $entry->offer_expires_at->isFuture()) {
                    return 0; // answered in the meantime
                }

                $entry->update(['status' => 'expired']);
                Notifier::send($entry->athlete?->user_id, 'The free seat was not booked in time', "{$slot->displayName()}: you are no longer on the waiting list.", 'booking', '/bookings');
                $this->release($slot);

                return 1;
            });
        }

        // Seats that became free while the first in line had something else at that time.
        $waitingSlots = WaitlistEntry::where('status', 'waiting')->when($slotId, fn ($q) => $q->where('slot_id', $slotId))
            ->whereHas('slot', fn ($q) => $q->bookable())->distinct()->pluck('slot_id');
        foreach ($waitingSlots as $id) {
            DB::transaction(fn () => $this->offerFreeSeats($this->lock($id)));
        }

        // Queues of sessions that already started.
        WaitlistEntry::open()->whereHas('slot', fn ($q) => $q->where('start_time', '<=', now()))->where('status', 'waiting')->update(['status' => 'closed']);

        return $expired;
    }

    /** The provider cancelled the session. */
    public function close(AvailabilitySlot $slot): void
    {
        foreach (WaitlistEntry::open()->where('slot_id', $slot->slot_id)->with('athlete')->get() as $entry) {
            $entry->update(['status' => 'closed']);
            Notifier::send($entry->athlete?->user_id, 'Session cancelled', "{$slot->displayName()} was cancelled, so its waiting list is closed.", 'booking', '/bookings');
        }
    }

    /** The provider moved the session. */
    public function moved(AvailabilitySlot $slot, Carbon|\Carbon\CarbonImmutable $start): void
    {
        $when = $start->timezone(config('fitsync.timezone'))->format('D d M, H:i');
        foreach (WaitlistEntry::open()->where('slot_id', $slot->slot_id)->with('athlete')->get() as $entry) {
            Notifier::send($entry->athlete?->user_id, 'Session rescheduled', "{$slot->displayName()}, where you are on the waiting list, moved to {$when}.", 'booking', '/bookings');
        }
    }

    private function lock(int $slotId): ?AvailabilitySlot
    {
        return AvailabilitySlot::whereKey($slotId)->lockForUpdate()->first();
    }
}
