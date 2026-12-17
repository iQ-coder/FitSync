<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Trainer;
use App\Services\Notifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The athlete decides which trainers can see their health notes, workouts and progress. */
class MyTrainersController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $trainers = $request->user()->athlete->trainers()
            ->wherePivotIn('status', ['pending', 'active'])
            ->with('user')
            ->get()
            ->sortBy(fn (Trainer $t) => ($t->pivot->status === 'pending' ? '0' : '1').$t->user?->name);

        return response()->json(['data' => $trainers->map(fn (Trainer $t) => [
            'trainer_id' => $t->trainer_id,
            'name' => $t->user?->name,
            'specialty' => $t->specialtyLabel(),
            'verified' => $t->isApproved(),
            'status' => $t->pivot->status,
            'since' => $t->pivot->start_date,
        ])->values()]);
    }

    public function accept(Request $request, string $trainerId): JsonResponse
    {
        $athlete = $request->user()->athlete;
        $trainer = $athlete->trainers()->wherePivot('status', 'pending')->findOrFail($trainerId);

        $athlete->trainers()->updateExistingPivot($trainer->trainer_id, [
            'status' => 'active',
            'start_date' => now(config('fitsync.timezone'))->toDateString(),
        ]);
        Notifier::send($trainer->user_id, 'Trainee request accepted', "{$request->user()->name} accepted. You can now see their progress.", 'plan', "/trainees/{$athlete->athlete_id}");

        return response()->json(['message' => 'Accepted. This trainer can now see your progress.']);
    }

    /** Declines a request, or stops sharing with a current trainer. */
    public function destroy(Request $request, string $trainerId): JsonResponse
    {
        $athlete = $request->user()->athlete;
        $trainer = $athlete->trainers()->wherePivotIn('status', ['pending', 'active'])->findOrFail($trainerId);
        $pending = $trainer->pivot->status === 'pending';

        $athlete->trainers()->updateExistingPivot($trainer->trainer_id, ['status' => $pending ? 'declined' : 'ended']);

        // A declined trainer only knows the email they typed, so the name stays out of it.
        $pending
            ? Notifier::send($trainer->user_id, 'Trainee request declined', "{$request->user()->email} did not accept your request.", 'plan', '/trainees')
            : Notifier::send($trainer->user_id, 'Trainee stopped sharing', "{$request->user()->name} no longer shares their progress with you.", 'plan', '/trainees');

        return response()->json(['message' => $pending ? 'Request declined.' : 'This trainer can no longer see your progress.']);
    }
}
