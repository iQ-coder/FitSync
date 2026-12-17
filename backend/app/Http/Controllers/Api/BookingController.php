<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AvailabilitySlot;
use App\Models\Booking;
use App\Models\User;
use App\Services\BookingService;
use App\Services\CalendarFile;
use App\Services\Notifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Use cases "Book Training & Payment" and "Start Video Session".
 */
class BookingController extends Controller
{
    private const RELATIONS = ['payment.invoice', 'athlete.user', 'trainer.user', 'nutritionist.user', 'gym.owner.user', 'review', 'slot'];

    public function __construct(private BookingService $bookings)
    {
    }

    /** Athlete: own bookings. Provider: bookings of their sessions. */
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'scope' => ['sometimes', Rule::in(['upcoming', 'past', 'all'])],
            'status' => ['sometimes', Rule::in(['pending', 'confirmed', 'rejected', 'cancelled', 'completed'])],
        ]);

        $user = $request->user();
        $scope = $data['scope'] ?? 'all';

        $query = $user->hasRole(User::ROLE_ATHLETE)
            ? Booking::where('athlete_id', $user->athlete->athlete_id)
            : Booking::forProvider($user);

        $bookings = $query->with(self::RELATIONS)
            ->when(isset($data['status']), fn ($q) => $q->where('status', $data['status']))
            ->when($scope === 'upcoming', fn ($q) => $q->where('ends_at', '>=', now())->orderBy('scheduled_at'))
            ->when($scope === 'past', fn ($q) => $q->where('ends_at', '<', now())->orderByDesc('scheduled_at'))
            ->when($scope === 'all', fn ($q) => $q->orderByDesc('scheduled_at'))
            ->limit(200)
            ->get();

        return response()->json([
            'data' => $bookings->map(fn (Booking $b) => $b->toApiArray())->values(),
        ]);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $booking = Booking::with(self::RELATIONS)->findOrFail($id);
        abort_unless($booking->isParticipant($request->user()), 404);

        return response()->json(['data' => $booking->toApiArray()]);
    }

    /** Opened by the phone's calendar; the signature in the link is the permission. */
    public function calendar(string $id): Response
    {
        $booking = Booking::with(self::RELATIONS)->where('status', 'confirmed')->findOrFail($id);

        return response(CalendarFile::forBooking($booking), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'inline; filename="fitsync.ics"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'slot_id' => ['required', 'integer'],
            'payment_method' => ['required', Rule::in(['card', 'cash'])],
            'card' => ['required_if:payment_method,card', 'array'],
            'card.number' => ['required_if:payment_method,card', 'string', 'max:23'],
            'card.exp_month' => ['required_if:payment_method,card', 'integer', 'between:1,12'],
            'card.exp_year' => ['required_if:payment_method,card', 'integer', 'between:0,2100'],
            'card.cvc' => ['required_if:payment_method,card', 'string', 'max:4'],
            'card.name' => ['sometimes', 'nullable', 'string', 'max:100'],
        ]);

        $result = $this->bookings->book(
            $request->user()->athlete,
            (int) $data['slot_id'],
            $data['payment_method'],
            $data['card'] ?? []
        );

        return match ($result['status']) {
            'booked' => response()->json([
                'message' => $result['message'],
                'data' => $result['booking']->toApiArray(),
            ], 201),
            'full' => response()->json([
                'message' => $result['message'],
                'alternatives' => $result['alternatives'],
            ], 409),
            'clash' => response()->json([
                'message' => $result['message'],
                'clash' => [
                    'provider_name' => $result['clash']->providerName(),
                    'scheduled_at' => $result['clash']->scheduled_at->toIso8601String(),
                    'ends_at' => $result['clash']->ends_at->toIso8601String(),
                ],
            ], 409),
            'payment_failed' => response()->json(['message' => $result['message']], 402),
            'duplicate' => response()->json(['message' => $result['message']], 409),
            default => response()->json(['message' => $result['message']], 410),
        };
    }

    public function cancel(Request $request, string $id): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['sometimes', 'nullable', 'string', 'max:255'],
            // The refund the athlete saw on the screen.
            'expected_refund' => ['sometimes', 'nullable', 'numeric', 'min:0'],
        ]);
        $booking = Booking::with(self::RELATIONS)->findOrFail($id);
        $user = $request->user();

        abort_unless($booking->isParticipant($user), 404);

        if (! in_array($booking->status, Booking::ACTIVE_STATUSES, true)) {
            return response()->json(['message' => 'Only pending or confirmed bookings can be cancelled.'], 409);
        }

        if ($booking->scheduled_at->isPast()) {
            return response()->json(['message' => 'A session that already started cannot be cancelled.'], 409);
        }

        // The free period ended while the page was open: nobody should lose money without seeing it first.
        if (isset($data['expected_refund']) && $booking->refundAmount($booking->isAthlete($user)) < (float) $data['expected_refund']) {
            return response()->json(['message' => 'Free cancellation has just ended. Check the new refund and try again.'], 409);
        }

        $booking = $this->bookings->cancel($booking, $user, $data['reason'] ?? null);
        $payment = $booking->payment;

        return response()->json([
            'message' => match (true) {
                $payment?->status === 'partially_refunded' => 'Booking cancelled. Part of the payment is refunded.',
                $payment?->status === 'refunded' && $payment->amount > 0 => 'Booking cancelled. The payment is refunded.',
                default => 'Booking cancelled.',
            },
            'data' => $booking->fresh(self::RELATIONS)->toApiArray(),
        ]);
    }

    /** Provider accepts a pay-on-arrival request (FR 25). */
    public function accept(Request $request, string $id): JsonResponse
    {
        $booking = $this->providerBooking($request, $id);

        if ($booking->status !== 'pending') {
            return response()->json(['message' => 'Only pending bookings can be accepted.'], 409);
        }

        $this->bookings->accept($booking);

        return response()->json(['message' => 'Booking accepted.', 'data' => $booking->fresh(self::RELATIONS)->toApiArray()]);
    }

    public function reject(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['reason' => ['sometimes', 'nullable', 'string', 'max:255']]);
        $booking = $this->providerBooking($request, $id);

        if ($booking->status !== 'pending') {
            return response()->json(['message' => 'Only pending bookings can be rejected.'], 409);
        }

        $this->bookings->reject($booking, $data['reason'] ?? null);

        return response()->json(['message' => 'Booking rejected.', 'data' => $booking->fresh(self::RELATIONS)->toApiArray()]);
    }

    public function complete(Request $request, string $id): JsonResponse
    {
        $booking = $this->providerBooking($request, $id);

        if ($booking->status !== 'confirmed') {
            return response()->json(['message' => 'Only confirmed bookings can be completed.'], 409);
        }

        if ($booking->scheduled_at->isFuture()) {
            return response()->json(['message' => 'The session has not started yet.'], 409);
        }

        $booking->update(['status' => 'completed']);

        Notifier::send(
            $booking->athlete?->user_id,
            'How was your session?',
            "Your session with {$booking->providerName()} is complete. Leave a review to help other athletes.",
            'booking',
            '/bookings'
        );

        return response()->json(['message' => 'Session marked as completed.', 'data' => $booking->fresh(self::RELATIONS)->toApiArray()]);
    }

    /** Provider records the cash received at the venue. */
    public function markPaid(Request $request, string $id): JsonResponse
    {
        $booking = $this->providerBooking($request, $id);
        $payment = $booking->payment;

        if (! $payment || $payment->method !== 'cash' || $payment->status !== 'pending') {
            return response()->json(['message' => 'There is no pending cash payment for this booking.'], 409);
        }

        if ($booking->status !== 'confirmed' && $booking->status !== 'completed') {
            return response()->json(['message' => 'Accept the booking before recording the payment.'], 409);
        }

        $this->bookings->markCashPaid($payment, $request->user());

        return response()->json(['message' => 'Payment recorded and invoice issued.', 'data' => $booking->fresh(self::RELATIONS)->toApiArray()]);
    }

    /**
     * Use case 2 "Start Video Session": checks the time and the participant,
     * creates a secure room (unguessable Jitsi Meet room name) and marks the
     * session as in progress.
     */
    public function join(Request $request, string $id): JsonResponse
    {
        $booking = Booking::with(self::RELATIONS)->findOrFail($id);
        $user = $request->user();

        abort_unless($booking->isParticipant($user), 404);

        if ($booking->session_mode !== 'online') {
            return response()->json(['message' => 'This is an in-person session.'], 409);
        }

        if ($booking->status !== 'confirmed') {
            return response()->json(['message' => 'Only confirmed sessions can be joined.'], 409);
        }

        $opensAt = $booking->scheduled_at->copy()->subMinutes((int) config('fitsync.video.early_join_minutes', 10));

        if (now()->lt($opensAt)) {
            return response()->json([
                'message' => 'The session has not started yet.',
                'opens_at' => $opensAt->toIso8601String(),
            ], 423);
        }

        if ($booking->hasEnded()) {
            return response()->json(['message' => 'This session has already ended.'], 410);
        }

        DB::transaction(function () use ($booking, $user) {
            // Everybody in a group session shares one room, so the first to join creates it for all.
            AvailabilitySlot::whereKey($booking->slot_id)->lockForUpdate()->first();
            $group = Booking::where('slot_id', $booking->slot_id)->where('status', 'confirmed')->with('athlete')->get();

            $booking->meeting_link = $group->firstWhere('meeting_link', '!=', null)?->meeting_link
                ?? rtrim((string) config('fitsync.video.base_url'), '/').'/FitSync-'.$booking->booking_id.'-'.Str::lower(Str::random(20));

            if ($booking->isAthlete($user)) {
                if (! $booking->started_at) {
                    $booking->started_at = now();
                    Notifier::send($booking->providerUser(), 'Session started', "{$user->name} joined the video session. Join now.", 'booking', '/bookings');
                }
            } else {
                // The provider opens the session for every athlete at once.
                foreach ($group->whereNull('started_at') as $b) {
                    Notifier::send($b->athlete?->user_id, 'Session started', "{$user->name} joined the video session. Join now.", 'booking', '/bookings');
                    $b->update(['started_at' => now(), 'meeting_link' => $booking->meeting_link]);
                }
                $booking->started_at ??= now();
            }

            $booking->save();
        });

        return response()->json([
            'message' => 'Session is live.',
            'meeting_link' => $booking->meeting_link,
            'session_status' => 'in_progress',
            'data' => $booking->fresh(self::RELATIONS)->toApiArray(),
        ]);
    }

    /** Alternative flow: if video fails, continue the session in the in-app chat. */
    public function fallbackToChat(Request $request, string $id): JsonResponse
    {
        $booking = Booking::with(self::RELATIONS)->findOrFail($id);
        $user = $request->user();

        abort_unless($booking->isParticipant($user), 404);

        if ($booking->status !== 'confirmed') {
            return response()->json(['message' => 'Only confirmed sessions can switch to chat.'], 409);
        }

        $booking->update(['fallback_to_chat' => true]);

        $other = $booking->isAthlete($user) ? $booking->providerUser() : $booking->athlete?->user;

        Notifier::send($other, 'Session moved to chat', "{$user->name} switched the session to text chat because of a connection problem.", 'message', '/messages?user='.$user->id);

        return response()->json([
            'message' => 'The session continues in chat.',
            'chat_user_id' => $other?->id,
            'data' => $booking->fresh(self::RELATIONS)->toApiArray(),
        ]);
    }

    private function providerBooking(Request $request, string $id): Booking
    {
        return Booking::forProvider($request->user())->with(self::RELATIONS)->findOrFail($id);
    }
}
