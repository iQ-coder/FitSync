<?php

namespace App\Services;

use App\Models\Athlete;
use App\Models\AvailabilitySlot;
use App\Models\Booking;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Booking + payment flow (use case "Book Training & Payment").
 *
 *  card -> charged immediately; on success the booking is confirmed,
 *          a paid payment and an invoice are created; on failure nothing
 *          is booked and the athlete gets the reason.
 *  cash -> "pay on arrival": the seat is reserved, the booking waits for
 *          the provider to accept it (FR 25) and the payment stays pending
 *          until the provider marks it as paid.
 */
class BookingService
{
    public function __construct(private PaymentGateway $gateway, private WaitingList $waiting)
    {
    }

    /**
     * @return array{status: string, booking?: Booking, message: string, alternatives?: Collection}
     *   status: booked | full | unavailable | duplicate | clash | price_changed | payment_failed
     */
    public function book(Athlete $athlete, int $slotId, string $method, array $card = [], ?float $shownPrice = null): array
    {
        $this->waiting->expireOffers($slotId);

        return DB::transaction(function () use ($athlete, $slotId, $method, $card, $shownPrice) {
            /** @var AvailabilitySlot|null $slot */
            $slot = AvailabilitySlot::whereKey($slotId)->lockForUpdate()->first();

            if (! $slot || $slot->status !== 'open' || $slot->start_time->isPast()) {
                return ['status' => 'unavailable', 'message' => 'This session is no longer available.'];
            }

            $provider = $slot->providerUser();
            if (! $provider || ! $provider->is_active || ! $this->providerIsListed($slot)) {
                return ['status' => 'unavailable', 'message' => 'This provider is not accepting bookings.'];
            }

            $alreadyBooked = Booking::where('athlete_id', $athlete->athlete_id)
                ->where('slot_id', $slot->slot_id)
                ->active()
                ->exists();

            if ($alreadyBooked) {
                return ['status' => 'duplicate', 'message' => 'You have already booked this session.'];
            }

            // One booking at a time per athlete, so two taps cannot both pass the check below.
            Athlete::whereKey($athlete->athlete_id)->lockForUpdate()->first();
            if ($clash = self::clash($athlete->athlete_id, $slot)) {
                return ['status' => 'clash', 'message' => 'You already have a session at that time.', 'clash' => $clash];
            }

            // A seat held for this athlete from the waiting list is already counted.
            $entry = $this->waiting->entry($slot->slot_id, $athlete->athlete_id);
            $held = $entry?->status === 'offered';

            if (! $held && $slot->booked_count >= $slot->capacity) {
                return [
                    'status' => 'full',
                    'message' => 'This session is full. Here are other available sessions.',
                    'alternatives' => $this->alternatives($slot, $athlete->athlete_id),
                ];
            }

            ['price' => $price, 'type' => $priceType] = $slot->priceFor($athlete->load('memberships'));
            if ($shownPrice !== null && $price > $shownPrice) {
                return ['status' => 'price_changed', 'message' => 'The price has changed. Open the page again to see the new one.'];
            }
            $charge = null;

            if ($method === 'card' && $price > 0) {
                $charge = $this->gateway->charge($price, $card);

                if (! $charge['success']) {
                    Notifier::send(
                        $athlete->user_id,
                        'Payment failed',
                        'Your booking was not completed: '.$charge['message'],
                        'payment',
                        '/discover'
                    );

                    return ['status' => 'payment_failed', 'message' => $charge['message']];
                }
            }

            // Free sessions and card payments are confirmed right away.
            $confirmed = $method === 'card' || $price <= 0;

            $booking = Booking::create([
                'athlete_id' => $athlete->athlete_id,
                'slot_id' => $slot->slot_id,
                'trainer_id' => $slot->trainer_id,
                'nutritionist_id' => $slot->nutritionist_id,
                'gym_id' => $slot->gym_id,
                'session_type' => $slot->sessionType(),
                'session_mode' => $slot->session_mode,
                'scheduled_at' => $slot->start_time,
                'ends_at' => $slot->end_time,
                'price' => $price,
                'price_type' => $priceType,
                'status' => $confirmed ? 'confirmed' : 'pending',
            ]);

            if (! $held) {
                $slot->increment('booked_count');
            }
            $entry?->update(['status' => 'booked']);

            $payment = Payment::create([
                'athlete_id' => $athlete->athlete_id,
                'booking_id' => $booking->booking_id,
                'amount' => $price,
                'method' => $method,
                'status' => ($charge !== null || $price <= 0) ? 'paid' : 'pending',
                'transaction_id' => $charge['transaction_id'] ?? null,
                'card_last4' => $charge['card_last4'] ?? null,
                'card_brand' => $charge['card_brand'] ?? null,
                'payment_date' => ($charge !== null || $price <= 0) ? now() : null,
            ]);

            if ($charge !== null) {
                $this->issueInvoice($payment);
            }

            $this->linkAthleteToProvider($booking);

            $when = $slot->start_time->timezone(config('fitsync.timezone'))->format('D d M, H:i');
            $athleteName = $athlete->user?->name ?? 'An athlete';

            Notifier::send(
                $athlete->user_id,
                $confirmed ? 'Booking confirmed' : 'Booking request sent',
                $confirmed
                    ? "Your session with {$slot->providerName()} on {$when} is confirmed."
                    : "Your request for {$when} was sent to {$slot->providerName()}. Pay on arrival once it is accepted.",
                'booking',
                '/bookings'
            );

            Notifier::send(
                $provider,
                $confirmed ? 'New booking' : 'New booking request',
                $confirmed
                    ? "{$athleteName} booked your session on {$when}."
                    : "{$athleteName} wants to book your session on {$when} (pay on arrival). Please accept or reject it.",
                'booking',
                '/bookings'
            );

            return [
                'status' => 'booked',
                'booking' => $booking->fresh(['payment.invoice', 'athlete.user', 'trainer.user', 'nutritionist.user', 'gym.owner.user']),
                'message' => $confirmed ? 'Booking confirmed.' : 'Booking request sent. Waiting for the provider to accept it.',
            ];
        });
    }

    /**
     * Athlete or provider cancels a pending/confirmed booking. A paid card payment goes back in full,
     * or in part when the athlete cancels late (config fitsync.cancellation).
     */
    public function cancel(Booking $booking, User $by, ?string $reason = null): Booking
    {
        return DB::transaction(function () use ($booking, $by, $reason) {
            $booking = Booking::whereKey($booking->booking_id)->lockForUpdate()->firstOrFail();

            $byAthlete = $booking->isAthlete($by);
            $this->releaseSeat($booking);
            $this->settlePaymentOnCancel($booking, $byAthlete);

            $booking->update([
                'status' => 'cancelled',
                'cancel_reason' => $reason,
            ]);

            $when = $booking->scheduled_at->timezone(config('fitsync.timezone'))->format('D d M, H:i');
            $other = $byAthlete ? $booking->providerUser() : $booking->athlete?->user;

            Notifier::send(
                $other,
                'Booking cancelled',
                "The session on {$when} was cancelled by {$by->name}".($reason ? ": {$reason}" : '.').$this->refundNote($booking->payment, $byAthlete),
                'booking',
                '/bookings'
            );

            return $booking;
        });
    }

    /** Provider accepts a pending (pay-on-arrival) booking. */
    public function accept(Booking $booking): Booking
    {
        $booking->update(['status' => 'confirmed']);

        $when = $booking->scheduled_at->timezone(config('fitsync.timezone'))->format('D d M, H:i');
        Notifier::send(
            $booking->athlete?->user_id,
            'Booking confirmed',
            "{$booking->providerName()} accepted your booking on {$when}.",
            'booking',
            '/bookings'
        );

        return $booking;
    }

    /** Provider rejects a pending booking (e.g. the gym is at capacity). */
    public function reject(Booking $booking, ?string $reason): Booking
    {
        return DB::transaction(function () use ($booking, $reason) {
            $booking = Booking::whereKey($booking->booking_id)->lockForUpdate()->firstOrFail();

            $this->releaseSeat($booking);
            $this->settlePaymentOnCancel($booking, byAthlete: false);

            $booking->update(['status' => 'rejected', 'cancel_reason' => $reason]);

            Notifier::send(
                $booking->athlete?->user_id,
                'Booking rejected',
                "{$booking->providerName()} could not accept your booking".($reason ? ": {$reason}" : '.'),
                'booking',
                '/bookings'
            );

            return $booking;
        });
    }

    /** Provider records a cash payment received at the venue. */
    public function markCashPaid(Payment $payment, User $by): Payment
    {
        $payment->update([
            'status' => 'paid',
            'payment_date' => now(),
            'confirmed_by_user_id' => $by->id,
            'confirmed_at' => now(),
        ]);

        $this->issueInvoice($payment);

        return $payment->fresh('invoice');
    }

    public function issueInvoice(Payment $payment): Invoice
    {
        return Invoice::firstOrCreate(
            ['payment_id' => $payment->payment_id],
            [
                'invoice_number' => 'INV-'.now()->format('Ym').'-'.str_pad((string) $payment->payment_id, 6, '0', STR_PAD_LEFT),
                'amount' => $payment->amount,
                'issued_at' => now(),
            ]
        );
    }

    /** The athlete's own active booking that overlaps this slot, if any. Back-to-back sessions are fine. */
    public static function clash(int $athleteId, AvailabilitySlot $slot): ?Booking
    {
        return Booking::where('athlete_id', $athleteId)
            ->active()
            ->where('slot_id', '!=', $slot->slot_id)
            ->where('scheduled_at', '<', $slot->end_time)
            ->where('ends_at', '>', $slot->start_time)
            ->orderBy('scheduled_at')
            ->first();
    }

    /** Up to five other bookable sessions: same provider first, then similar providers. */
    public function alternatives(AvailabilitySlot $slot, ?int $athleteId = null): Collection
    {
        $base = AvailabilitySlot::bookable()
            ->where('slot_id', '!=', $slot->slot_id)
            ->with(['trainer.user', 'nutritionist.user', 'gym.owner.user'])
            ->orderBy('start_time');

        $sameProvider = (clone $base)
            ->where(fn ($q) => $slot->trainer_id
                ? $q->where('trainer_id', $slot->trainer_id)
                : ($slot->nutritionist_id
                    ? $q->where('nutritionist_id', $slot->nutritionist_id)
                    : $q->where('gym_id', $slot->gym_id)))
            ->limit(5)
            ->get();

        $athlete = $athleteId ? Athlete::with('memberships')->find($athleteId) : null;
        $column = $slot->trainer_id ? 'trainer_id' : ($slot->nutritionist_id ? 'nutritionist_id' : 'gym_id');

        $similar = (clone $base)
            ->whereNotNull($column)
            ->whereNotIn('slot_id', $sameProvider->pluck('slot_id'))
            ->limit(5 - $sameProvider->count())
            ->get();

        return $sameProvider->concat($similar)
            ->filter(fn (AvailabilitySlot $s) => $this->providerIsListed($s) && ! ($athleteId && self::clash($athleteId, $s)))
            ->map(fn (AvailabilitySlot $s) => $s->toApiArray($athlete))
            ->values();
    }

    public function providerIsListed(AvailabilitySlot $slot): bool
    {
        return match (true) {
            $slot->trainer_id !== null => (bool) $slot->trainer?->isApproved(),
            $slot->nutritionist_id !== null => (bool) $slot->nutritionist?->isApproved(),
            default => (bool) $slot->gym?->is_active,
        };
    }

    private function releaseSeat(Booking $booking): void
    {
        if (! in_array($booking->status, Booking::ACTIVE_STATUSES, true)) {
            return;
        }

        // The seat goes to the first athlete on the waiting list, if there is one.
        $this->waiting->release(AvailabilitySlot::whereKey($booking->slot_id)->lockForUpdate()->firstOrFail());
    }

    /** What the other person should know about the money. */
    private function refundNote(?Payment $payment, bool $byAthlete): string
    {
        $money = fn (float $amount) => number_format($amount).' '.config('fitsync.currency');

        return match (true) {
            $byAthlete && $payment?->status === 'partially_refunded' => " It was a late cancellation, so you keep {$money($payment->keptAmount())}.",
            ! $byAthlete && $payment?->status === 'refunded' && $payment->amount > 0 => " You get the full {$money((float) $payment->amount)} back.",
            default => '',
        };
    }

    private function settlePaymentOnCancel(Booking $booking, bool $byAthlete): void
    {
        $payment = $booking->payment;

        if (! $payment) {
            return;
        }

        if ($payment->status === 'paid' && $payment->method === 'card') {
            $refund = $booking->refundAmount($byAthlete);
            if ($refund > 0) {
                $this->gateway->refund($payment->transaction_id, $refund);
            }

            // With nothing to give back (a 0% rule) the payment simply stays paid.
            if ($refund >= (float) $payment->amount) {
                $payment->update(['status' => 'refunded', 'refunded_amount' => $refund]);
            } elseif ($refund > 0) {
                $payment->update(['status' => 'partially_refunded', 'refunded_amount' => $refund]);
            }
        } elseif ($payment->status === 'pending') {
            $payment->update(['status' => 'cancelled']);
        }
    }

    private function linkAthleteToProvider(Booking $booking): void
    {
        if ($booking->trainer_id) {
            self::link($booking->athlete->trainers(), $booking->trainer_id);
        }

        if ($booking->nutritionist_id) {
            self::link($booking->athlete->nutritionists(), $booking->nutritionist_id);
        }
    }

    /**
     * Creates the athlete <-> provider relationship (athlete_trainers /
     * athlete_nutritionists) or re-activates it, keeping the original start date.
     */
    public static function link(\Illuminate\Database\Eloquent\Relations\BelongsToMany $relation, int $relatedId): void
    {
        if ($relation->wherePivot($relation->getRelatedPivotKeyName(), $relatedId)->exists()) {
            $relation->updateExistingPivot($relatedId, ['status' => 'active']);

            return;
        }

        $relation->attach($relatedId, [
            'start_date' => now(config('fitsync.timezone'))->toDateString(),
            'status' => 'active',
        ]);
    }
}
