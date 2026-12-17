<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Athlete;
use App\Models\Booking;
use App\Services\AttendanceBook;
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
                        'attendance' => $b->attendance,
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

    /** Everybody who is not marked yet was there. */
    public function allCame(Request $request, string $slotId, AttendanceBook $book): JsonResponse
    {
        $bookings = AttendanceBook::open($request->user())->where('slot_id', $slotId)->get();
        abort_if($bookings->isEmpty(), 404);

        $bookings->whereNull('attendance')->each(fn (Booking $b) => $book->mark($b, true));

        return response()->json(['message' => 'Attendance saved.']);
    }
}
