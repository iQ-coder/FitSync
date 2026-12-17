<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AvailabilitySlot;
use App\Models\Booking;
use App\Models\WaitlistEntry;
use App\Services\BookingService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The weekly class timetable. */
class ClassController extends Controller
{
    /** Seven days of classes, starting on `from` (default today). */
    public function index(Request $request, BookingService $bookings): JsonResponse
    {
        $data = $request->validate(['from' => ['sometimes', 'date_format:Y-m-d']]);
        $tz = config('fitsync.timezone');
        $from = CarbonImmutable::createFromFormat('!Y-m-d', $data['from'] ?? now($tz)->toDateString(), $tz);

        $classes = AvailabilitySlot::whereNotNull('title')
            ->where('status', 'open')
            ->where('start_time', '>', max(now(), $from->utc()))
            ->where('start_time', '<', $from->addDays(7)->utc())
            ->with(['trainer.user', 'nutritionist.user', 'gym.owner.user', 'coach.user'])
            ->orderBy('start_time')
            ->get()
            ->filter(fn (AvailabilitySlot $s) => $bookings->providerIsListed($s) && $s->providerUser()?->is_active);

        $athlete = $request->user()->athlete?->load('memberships');
        $mine = $athlete?->athlete_id ?? 0;
        $booked = Booking::where('athlete_id', $mine)->active()->whereIn('slot_id', $classes->pluck('slot_id'))->pluck('slot_id');
        $waiting = WaitlistEntry::open()->where('athlete_id', $mine)->whereIn('slot_id', $classes->pluck('slot_id'))->get()->keyBy('slot_id');

        return response()->json([
            'from' => $from->toDateString(),
            'data' => $classes->map(fn (AvailabilitySlot $s) => $s->toApiArray($athlete) + [
                'booked' => $booked->contains($s->slot_id),
                'waiting' => $waiting->get($s->slot_id)?->toApiArray(),
            ])->values(),
        ]);
    }
}
