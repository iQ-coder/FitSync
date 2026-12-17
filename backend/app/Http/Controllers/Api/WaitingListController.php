<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\WaitlistEntry;
use App\Services\WaitingList;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WaitingListController extends Controller
{
    public function __construct(private WaitingList $waiting)
    {
    }

    /** The athlete's places in line, offered seats first. */
    public function index(Request $request): JsonResponse
    {
        $entries = WaitlistEntry::open()
            ->where('athlete_id', $request->user()->athlete->athlete_id)
            // An offer that ran out counts as gone, also before the scheduler passes it on.
            ->where(fn ($q) => $q->where('status', 'waiting')->orWhere('offer_expires_at', '>', now()))
            ->whereHas('slot', fn ($q) => $q->where('status', 'open')->where('start_time', '>', now()))
            ->with(['slot.trainer.user', 'slot.nutritionist.user', 'slot.gym', 'slot.coach.user'])
            ->get()
            ->sortBy(fn (WaitlistEntry $e) => ($e->status === 'offered' ? '0' : '1').$e->slot->start_time->toIso8601String());

        $athlete = $request->user()->athlete->load('memberships');

        return response()->json(['data' => $entries->map(fn (WaitlistEntry $e) => $e->toApiArray() + ['slot' => $e->slot->toApiArray($athlete)])->values()]);
    }

    public function store(Request $request, string $id): JsonResponse
    {
        $problem = $this->waiting->join($request->user()->athlete, (int) $id);

        return $problem
            ? response()->json(['message' => $problem], 409)
            : response()->json(['message' => 'You are on the waiting list. We tell you when a seat is free.'], 201);
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        abort_unless($this->waiting->leave($request->user()->athlete, (int) $id), 404);

        return response()->json(['message' => 'You left the waiting list.']);
    }
}
