<?php

namespace App\Services;

use App\Models\Booking;

/**
 * Reminds athletes of confirmed sessions: the day before and one hour before.
 * Runs every minute with the other reminders. Somebody who booked after a
 * reminder's time does not get it, because they have just seen the booking.
 */
class BookingReminders
{
    public function dispatch(): int
    {
        $now = now();
        $sent = 0;

        $bookings = Booking::where('status', 'confirmed')
            ->where('scheduled_at', '>', $now)
            ->where('scheduled_at', '<=', $now->copy()->addDay())
            ->where(fn ($q) => $q->whereNull('reminded_day_at')->orWhereNull('reminded_hour_at'))
            ->with(['athlete.user', 'slot', 'trainer.user', 'nutritionist.user', 'gym'])
            ->get();

        foreach ($bookings as $b) {
            $hourBefore = $b->scheduled_at->copy()->subHour();
            $dayBefore = $b->scheduled_at->copy()->subDay();

            if ($now->gte($hourBefore)) {
                $column = 'reminded_hour_at';
                $due = $b->created_at->lte($hourBefore);
                $title = 'Your session starts soon';
            } else {
                $column = 'reminded_day_at';
                // Not so late that the one-hour reminder follows right after it.
                $due = $b->created_at->lte($dayBefore) && $now->lt($hourBefore->copy()->subHour());
                $title = 'Upcoming session';
            }

            if (! $due || $b->{$column} !== null || ! $b->athlete?->user?->is_active) {
                continue;
            }

            $b->update([$column => $now]);
            Notifier::send($b->athlete->user_id, $title, $this->message($b), 'booking', '/bookings');
            $sent++;
        }

        return $sent;
    }

    private function message(Booking $b): string
    {
        $when = $b->scheduled_at->timezone(config('fitsync.timezone'))->format('D d M, H:i');

        return implode(' ', array_filter([
            $b->displayName().", {$when}.",
            $b->session_mode === 'online' ? 'Join the video from My Bookings.' : null,
            $b->slot?->room ? "Room: {$b->slot->room}." : null,
            $b->slot?->what_to_bring ? "Bring: {$b->slot->what_to_bring}." : null,
        ]));
    }
}
