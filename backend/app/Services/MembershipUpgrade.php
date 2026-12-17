<?php

namespace App\Services;

use App\Models\GymMembership;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Standard -> VIP in the middle of a membership, for the price difference of the days that are left. */
class MembershipUpgrade
{
    public function __construct(private PaymentGateway $gateway, private BookingService $bookings)
    {
    }

    /**
     * @param  float  $shownPrice  the price on the screen; a higher one is never charged
     * @param  array|null  $card  null when the gym took the money at the desk
     * @return array{status: int, message: string, membership?: GymMembership}
     */
    public function run(int $membershipId, float $shownPrice, ?array $card, ?User $cashier = null): array
    {
        return DB::transaction(function () use ($membershipId, $shownPrice, $card, $cashier) {
            $old = GymMembership::whereKey($membershipId)->lockForUpdate()->with(['gym.owner', 'athlete.user'])->firstOrFail();
            $price = $old->upgradePrice();

            if ($price === null) {
                return ['status' => 409, 'message' => 'This membership cannot be upgraded.'];
            }
            if ($price > $shownPrice) {
                return ['status' => 409, 'message' => 'The price has changed. Open the page again to see the new one.'];
            }

            $charge = null;
            if ($card !== null && $price > 0) {
                $charge = $this->gateway->charge($price, $card);
                if (! $charge['success']) {
                    return ['status' => 402, 'message' => $charge['message']];
                }
            }

            // A new row, so the old purchase and its invoice stay as they were.
            $vip = $old->replicate(['upgraded_from']);
            $vip->fill([
                'tier' => 'vip',
                'price' => $price,
                'start_date' => now(config('fitsync.timezone'))->toDateString(),
                'upgraded_from' => $old->membership_id,
            ])->save();
            $old->update(['status' => 'upgraded']);

            $payment = Payment::create([
                'athlete_id' => $old->athlete_id,
                'membership_id' => $vip->membership_id,
                'amount' => $price,
                'method' => $card !== null ? 'card' : 'cash',
                'status' => 'paid',
                'transaction_id' => $charge['transaction_id'] ?? null,
                'card_last4' => $charge['card_last4'] ?? null,
                'card_brand' => $charge['card_brand'] ?? null,
                'payment_date' => now(),
                'confirmed_by_user_id' => $cashier?->id,
                'confirmed_at' => $cashier ? now() : null,
            ]);
            if ($price > 0) {
                $this->bookings->issueInvoice($payment);
            }

            $cashier
                ? Notifier::send($old->athlete?->user_id, 'You are a VIP member', "{$old->gym->name} upgraded your membership to VIP until {$vip->end_date->format('Y-m-d')}.", 'payment', '/memberships')
                : Notifier::send($old->gym->owner?->user_id, 'New VIP member', "{$old->athlete?->user?->name} upgraded to VIP at {$old->gym->name}.", 'payment', '/gym/members');

            return ['status' => 200, 'message' => 'Upgraded to VIP.', 'membership' => $vip->load('gym', 'athlete.user')];
        });
    }
}
