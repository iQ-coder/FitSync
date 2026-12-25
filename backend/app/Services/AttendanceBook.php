<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Who came to a booked session and who did not. The provider marks it (or the coach of a
 * gym class, or the check-in at the gate), and can correct it for two weeks.
 */
class AttendanceBook
{
    /** Bookings whose attendance this user may see and mark. */
    public static function bookingsOf(User $user): Builder
    {
        $coachId = $user->hasRole(User::ROLE_TRAINER) ? $user->trainer?->trainer_id : null;

        return Booking::query()
            ->whereIn('status', ['confirmed', 'completed'])
            ->where(fn ($q) => $q
                ->where(fn ($own) => $own->forProvider($user))
                ->when($coachId, fn ($or) => $or->orWhereHas('slot', fn ($s) => $s->where('coach_trainer_id', $coachId))));
    }

    /** Sessions that started and can still be marked. */
    public static function open(User $user): Builder
    {
        return self::bookingsOf($user)
            ->where('scheduled_at', '<=', now())
            ->where('ends_at', '>=', now()->subDays(Booking::ATTENDANCE_DAYS));
    }

    /**
     * Came / missed per athlete over the last 90 days, only for this provider's own sessions.
     *
     * @return Collection<int, array{came: int, missed: int}>  keyed by athlete_id
     */
    public static function history(User $user): Collection
    {
        return self::bookingsOf($user)
            ->whereNotNull('attendance')
            ->where('scheduled_at', '>=', now()->subDays(90))
            ->selectRaw("athlete_id, SUM(CASE WHEN attendance = 'attended' THEN 1 ELSE 0 END) as came, SUM(CASE WHEN attendance = 'missed' THEN 1 ELSE 0 END) as missed")
            ->groupBy('athlete_id')
            ->toBase()
            ->get()
            ->mapWithKeys(fn ($r) => [$r->athlete_id => ['came' => (int) $r->came, 'missed' => (int) $r->missed]]);
    }

    /** @param  bool  $scanned  the athlete's QR code was read, so they were really there */
    public function mark(Booking $booking, bool $came, bool $scanned = false): void
    {
        DB::transaction(function () use ($booking, $came, $scanned) {
            $b = Booking::whereKey($booking->booking_id)->lockForUpdate()->firstOrFail();
            $before = $b->attendance;
            $after = $came ? 'attended' : 'missed';

            if ($scanned && ! $b->checked_in_at) {
                $b->update(['checked_in_at' => now()]);
            }

            if ($before === $after) {
                return;
            }

            $b->update(['attendance' => $after, 'attendance_marked_at' => now()]);

            // Nobody pays on arrival without arriving.
            $payment = $b->payment;
            if ($payment?->method === 'cash' && $payment->status === ($came ? 'cancelled' : 'pending')) {
                $payment->update(['status' => $came ? 'pending' : 'cancelled']);
            }

            $when = $b->scheduled_at->timezone(config('fitsync.timezone'))->format('D d M, H:i');
            if (! $came) {
                Notifier::send($b->athlete?->user_id, 'Session marked as missed', "{$b->displayName()}, {$when}: you were marked as not there. If this is a mistake, send them a message.", 'booking', '/bookings');
            } elseif ($before === 'missed') {
                Notifier::send($b->athlete?->user_id, 'Attendance corrected', "{$b->displayName()}, {$when}: you are now marked as there.", 'booking', '/bookings');
            }

            $this->finish($b);
        });
    }

    /** Completes marked sessions once they are over; a video session must stay open until then. */
    public function finishEnded(): int
    {
        $bookings = Booking::where('status', 'confirmed')->whereNotNull('attendance')->where('ends_at', '<', now())->get();
        $bookings->each(fn (Booking $b) => $this->finish($b));

        return $bookings->count();
    }

    private function finish(Booking $b): void
    {
        if ($b->status !== 'confirmed' || ! $b->hasEnded()) {
            return;
        }

        $b->update(['status' => 'completed']);

        if ($b->attendance === 'attended' && ! $b->review()->exists()) {
            Notifier::send(
                $b->athlete?->user_id,
                'How was your session?',
                "Your session with {$b->providerName()} is complete. Leave a review to help other athletes.",
                'booking',
                '/bookings'
            );
        }
    }
}
