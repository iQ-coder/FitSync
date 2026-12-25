<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Athlete;
use App\Models\Booking;
use App\Services\AttendanceBook;
use App\Services\CheckInCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/** Trainers, nutritionists and gyms mark who came to their sessions. */
class AttendanceController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $sessions = AttendanceBook::open($user)
            ->with(['slot.coach.user', 'athlete.user', 'trainer.user', 'nutritionist.user', 'gym'])
            ->orderByDesc('scheduled_at')
            ->get()
            ->groupBy('slot_id')
            ->map(function (Collection $bookings) {
                /** @var Booking $first */
                $first = $bookings->first();

                return [
                    'slot_id' => $first->slot_id,
                    'title' => $first->slot?->title,
                    'session_type' => $first->session_type,
                    'gym_name' => $first->gym?->name,
                    'coach_name' => $first->slot?->coach?->user?->name,
                    'start_time' => $first->scheduled_at->toIso8601String(),
                    'end_time' => $first->ends_at->toIso8601String(),
                    'to_mark' => $bookings->whereNull('attendance')->count(),
                    'people' => $bookings->map(fn (Booking $b) => [
                        'booking_id' => $b->booking_id,
                        'name' => $b->athlete?->user?->name,
                        'photo_url' => $b->athlete?->user?->photoUrl(),
                        'attendance' => $b->attendance,
                        'checked_in' => $b->checked_in_at !== null,
                        'price_type' => $b->price_type,
                    ])->sortBy('name')->values(),
                ];
            });

        $history = AttendanceBook::history($user);
        $names = Athlete::with('user')->whereIn('athlete_id', $history->keys())->get()->keyBy('athlete_id');

        return response()->json([
            'sessions' => $sessions->values(),
            'people' => $history->map(fn (array $h, int $id) => $h + ['athlete_id' => $id, 'name' => $names[$id]?->user?->name])
                ->sortBy([['missed', 'desc'], ['came', 'asc'], ['name', 'asc']])->values(),
        ]);
    }

    public function update(Request $request, string $bookingId, AttendanceBook $book): JsonResponse
    {
        $data = $request->validate(['came' => ['required', 'boolean']]);
        $booking = AttendanceBook::bookingsOf($request->user())->findOrFail($bookingId);

        if ($booking->scheduled_at->isFuture()) {
            return response()->json(['message' => 'The session has not started yet.'], 409);
        }
        if (! $booking->canMarkAttendance()) {
            return response()->json(['message' => 'Attendance can only be changed for two weeks after the session.'], 409);
        }

        $book->mark($booking, (bool) $data['came']);

        return response()->json(['message' => 'Attendance saved.']);
    }

    /** The trainer scans the athlete's rotating QR code, the same one that opens the gym door. */
    public function checkIn(Request $request, CheckInCode $codes, AttendanceBook $book): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:200']]);
        $athleteId = $codes->verify($data['code']);
        $athlete = $athleteId ? Athlete::with('user')->find($athleteId) : null;

        if (! $athlete?->user?->is_active) {
            return response()->json(['message' => 'Invalid or expired QR code. Ask the athlete to open it again.'], 422);
        }

        // The current session comes first. The next one needs its own scan once this one is over.
        $booking = AttendanceBook::bookingsOf($request->user())
            ->with('slot')
            ->where('athlete_id', $athlete->athlete_id)
            ->where('session_mode', 'in_person')
            ->where('scheduled_at', '<=', now()->addHour())
            ->where('ends_at', '>=', now())
            ->orderBy('scheduled_at')
            ->first();

        if (! $booking) {
            return response()->json(['message' => 'This athlete has no session with you now. Check-in opens one hour before the session.'], 409);
        }

        $already = $booking->attendance === 'attended';
        $book->mark($booking, true, scanned: true);

        return response()->json([
            'message' => $already ? 'Already checked in.' : 'Checked in.',
            'athlete' => ['name' => $athlete->user->name, 'photo_url' => $athlete->user->photoUrl()],
            'title' => $booking->slot?->title,
            'session_type' => $booking->session_type,
            'start_time' => $booking->scheduled_at->toIso8601String(),
        ]);
    }

    /** Everybody who is not marked yet was there. */
    public function allCame(Request $request, string $slotId, AttendanceBook $book): JsonResponse
    {
        $bookings = AttendanceBook::open($request->user())->where('slot_id', $slotId)->get();
        abort_if($bookings->isEmpty(), 404);

        $bookings->whereNull('attendance')->each(fn (Booking $b) => $book->mark($b, true));

        return response()->json(['message' => 'Attendance saved.']);
    }
}
