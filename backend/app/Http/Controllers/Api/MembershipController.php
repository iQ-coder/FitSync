<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Athlete;
use App\Models\Gym;
use App\Models\GymMembership;
use App\Models\Payment;
use App\Services\BookingService;
use App\Services\CheckInCode;
use App\Services\MembershipUpgrade;
use App\Services\Notifier;
use App\Services\PaymentGateway;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Athlete side of gym memberships, and the rotating check-in QR code. */
class MembershipController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $athlete = $request->user()->athlete;
        $today = now(config('fitsync.timezone'))->toDateString();

        $athlete->memberships()
            ->where('status', 'active')
            ->whereDate('end_date', '<', $today)
            ->update(['status' => 'expired']);

        $memberships = $athlete->memberships()->with('gym')->latest('end_date')->get();

        return response()->json(['data' => $memberships->map(fn (GymMembership $m) => $m->toApiArray() + [
            'is_valid_today' => $m->status === 'active'
                && $m->start_date->toDateString() <= $today
                && $m->end_date->toDateString() >= $today,
        ])->values()]);
    }

    /** Buy (or renew) a membership online with a card, or reserve it to pay at the desk. */
    public function store(Request $request, PaymentGateway $gateway, BookingService $bookings): JsonResponse
    {
        $data = $request->validate([
            'gym_id' => ['required', 'integer'],
            'membership_type' => ['required', Rule::in(array_keys(config('fitsync.membership_months')))],
            'tier' => ['sometimes', Rule::in(['standard', 'vip'])],
            'payment_method' => ['required', Rule::in(['card', 'cash'])],
            'card' => ['required_if:payment_method,card', 'array'],
            'card.number' => ['required_if:payment_method,card', 'string', 'max:23'],
            'card.exp_month' => ['required_if:payment_method,card', 'integer', 'between:1,12'],
            'card.exp_year' => ['required_if:payment_method,card', 'integer', 'between:0,2100'],
            'card.cvc' => ['required_if:payment_method,card', 'string', 'max:4'],
        ]);

        $gym = Gym::where('is_active', true)->findOrFail($data['gym_id']);
        $athlete = $request->user()->athlete;

        $hasPending = $athlete->memberships()->where('gym_id', $gym->gym_id)->where('status', 'pending')->exists();
        if ($hasPending) {
            return response()->json(['message' => 'You already have a membership waiting for payment at this gym.'], 409);
        }

        $tier = $data['tier'] ?? 'standard';
        $price = $gym->membershipPrice($data['membership_type'], $tier);
        if ($price === null) {
            return response()->json(['message' => 'This gym has no VIP membership.'], 422);
        }
        $charge = null;

        if ($data['payment_method'] === 'card' && $price > 0) {
            $charge = $gateway->charge($price, $data['card']);

            if (! $charge['success']) {
                return response()->json(['message' => $charge['message']], 402);
            }
        }

        $paid = $charge !== null || $price <= 0;

        $membership = DB::transaction(function () use ($gym, $athlete, $data, $charge, $paid, $bookings, $tier) {
            $membership = self::createMembership($gym, $athlete, $data['membership_type'], null, $paid ? 'active' : 'pending', $tier);

            $payment = Payment::create([
                'athlete_id' => $athlete->athlete_id,
                'membership_id' => $membership->membership_id,
                'amount' => $membership->price,
                'method' => $data['payment_method'],
                'status' => $paid ? 'paid' : 'pending',
                'transaction_id' => $charge['transaction_id'] ?? null,
                'card_last4' => $charge['card_last4'] ?? null,
                'card_brand' => $charge['card_brand'] ?? null,
                'payment_date' => $paid ? now() : null,
            ]);

            if ($paid) {
                $bookings->issueInvoice($payment);
            }

            return $membership;
        });

        $label = ($tier === 'vip' ? 'VIP ' : '').$membership->membership_type;
        Notifier::send(
            $gym->owner?->user_id,
            $paid ? 'New member' : 'Membership awaiting payment',
            $paid
                ? "{$request->user()->name} bought a {$label} membership."
                : "{$request->user()->name} reserved a {$label} membership and will pay at the desk.",
            'payment',
            '/gym/members'
        );

        return response()->json([
            'message' => $paid
                ? 'Membership active until '.$membership->end_date->format('Y-m-d').'.'
                : 'Membership reserved. Pay at the gym desk to activate it.',
            'data' => $membership->load('gym')->toApiArray(),
        ], 201);
    }

    /** Standard -> VIP, paid online by card. */
    public function upgrade(Request $request, string $id, MembershipUpgrade $upgrade): JsonResponse
    {
        $data = $request->validate([
            'expected_price' => ['required', 'numeric', 'min:0'],
            'card' => ['required', 'array'],
            'card.number' => ['required', 'string', 'max:23'],
            'card.exp_month' => ['required', 'integer', 'between:1,12'],
            'card.exp_year' => ['required', 'integer', 'between:0,2100'],
            'card.cvc' => ['required', 'string', 'max:4'],
        ]);
        $membership = $request->user()->athlete->memberships()->findOrFail($id);
        $result = $upgrade->run($membership->membership_id, (float) $data['expected_price'], $data['card']);

        return response()->json(['message' => $result['message'], 'data' => ($result['membership'] ?? null)?->toApiArray()], $result['status']);
    }

    /** The member's rotating QR code (changes every 30 seconds). */
    public function checkInCode(Request $request, CheckInCode $codes): JsonResponse
    {
        $athlete = $request->user()->athlete;

        return response()->json([
            'code' => $codes->make($athlete->athlete_id),
            'expires_in' => $codes->secondsLeft(),
            'window_seconds' => (int) config('fitsync.check_in.window_seconds'),
        ]);
    }

    public function attendance(Request $request): JsonResponse
    {
        $rows = $request->user()->athlete->attendances()
            ->with('gym')
            ->latest('check_in_time')
            ->limit(50)
            ->get();

        return response()->json(['data' => $rows->map(fn ($a) => [
            'attendance_id' => $a->attendance_id,
            'gym' => $a->gym?->name,
            'check_in_time' => $a->check_in_time->toIso8601String(),
        ])->values()]);
    }

    /**
     * New membership period. If the athlete already has a valid membership
     * at this gym, the new period starts the day after it ends (renewal).
     */
    public static function createMembership(Gym $gym, Athlete $athlete, string $type, ?string $startDate = null, string $status = 'active', string $tier = 'standard'): GymMembership
    {
        $tz = config('fitsync.timezone');
        $months = (int) config('fitsync.membership_months')[$type];
        $price = $gym->membershipPrice($type, $tier);
        if ($price === null) {
            throw ValidationException::withMessages(['tier' => ['This gym has no VIP membership.']]);
        }

        $current = $athlete->memberships()
            ->where('gym_id', $gym->gym_id)
            ->where('status', 'active')
            ->whereDate('end_date', '>=', now($tz)->toDateString())
            ->orderByDesc('end_date')
            ->first();

        $start = $startDate
            ? CarbonImmutable::createFromFormat('!Y-m-d', $startDate, $tz)
            : ($current
                ? CarbonImmutable::parse($current->end_date->toDateString(), $tz)->addDay()
                : CarbonImmutable::now($tz)->startOfDay());

        return GymMembership::create([
            'athlete_id' => $athlete->athlete_id,
            'gym_id' => $gym->gym_id,
            'membership_type' => $type,
            'tier' => $tier,
            'price' => $price,
            'start_date' => $start->toDateString(),
            'end_date' => $start->addMonthsNoOverflow($months)->subDay()->toDateString(),
            'status' => $status,
        ]);
    }
}
