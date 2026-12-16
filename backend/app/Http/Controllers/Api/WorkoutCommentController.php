<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\WorkoutComment;
use App\Models\WorkoutSession;
use App\Services\Notifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The conversation under a workout: the athlete and their trainers. */
class WorkoutCommentController extends Controller
{
    public function storeByAthlete(Request $request, string $id): JsonResponse
    {
        $athlete = $request->user()->athlete;
        $session = $athlete->workoutSessions()->findOrFail($id);
        $comment = $this->create($request, $session);

        // Answer the trainers already in the conversation; otherwise tell all current trainers.
        $trainers = $athlete->trainers()->wherePivot('status', 'active')->pluck('user_id');
        $inThread = $trainers->intersect($session->comments()->pluck('user_id'));
        foreach ($inThread->isEmpty() ? $trainers : $inThread as $userId) {
            Notifier::send($userId, 'New comment on a workout', "{$request->user()->name} commented on \"{$session->title}\".",
                'plan', "/trainees/{$athlete->athlete_id}/workouts/{$session->session_id}");
        }

        return $this->created($comment);
    }

    public function storeByTrainer(Request $request, string $athleteId, string $id): JsonResponse
    {
        $athlete = $request->user()->trainer->trainee($athleteId);
        $session = $athlete->workoutSessions()->findOrFail($id);
        $comment = $this->create($request, $session);

        Notifier::send($athlete->user_id, 'Your trainer commented', "{$request->user()->name} commented on \"{$session->title}\".",
            'plan', "/workouts/{$session->session_id}");

        return $this->created($comment);
    }

    /** People can only take back their own comments. */
    public function destroy(Request $request, string $commentId): JsonResponse
    {
        WorkoutComment::where('user_id', $request->user()->id)->findOrFail($commentId)->delete();

        return response()->json(['message' => 'Comment deleted.']);
    }

    private function create(Request $request, WorkoutSession $session): WorkoutComment
    {
        $data = $request->validate(['content' => ['required', 'string', 'max:1000']]);

        return $session->comments()->create(['user_id' => $request->user()->id, 'content' => trim($data['content'])]);
    }

    private function created(WorkoutComment $comment): JsonResponse
    {
        return response()->json(['message' => 'Comment sent.', 'data' => $comment->load('user')->toApiArray()], 201);
    }
}
