<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Athlete;
use App\Models\Booking;
use App\Models\Exercise;
use App\Models\TrainingPlan;
use App\Models\User;
use App\Models\WorkoutSession;
use App\Services\Notifier;
use App\Services\TrainingStats;
use App\Services\WeeklyStreak;
use App\Services\WorkoutLogger;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Trainer dashboard (FR 12), program builder (FR 14, use case 3) and
 * trainee progress follow-up (FR 16).
 */
class TrainerController extends Controller
{
    /** FR 12: trainees with their status and current plan. */
    public function trainees(Request $request): JsonResponse
    {
        $trainer = $request->user()->trainer;

        $athletes = $trainer->athletes()->wherePivot('status', 'active')->with('user')->get();
        $pending = $trainer->athletes()->wherePivot('status', 'pending')->with('user')->get();

        return response()->json(['data' => $athletes->map(function (Athlete $a) use ($trainer) {
            $plan = $a->trainingPlans()->where('trainer_id', $trainer->trainer_id)->where('status', 'active')->latest('start_date')->first();
            $next = Booking::where('athlete_id', $a->athlete_id)
                ->where('trainer_id', $trainer->trainer_id)
                ->active()
                ->where('scheduled_at', '>=', now())
                ->orderBy('scheduled_at')
                ->first();

            return $a->toClientArray() + [
                'relationship_status' => $a->pivot->status,
                'since' => $a->pivot->start_date,
                'active_plan' => $plan ? ['training_plan_id' => $plan->training_plan_id, 'title' => $plan->title] : null,
                'adherence_7d' => $plan ? TrainingStats::adherence($plan, 7) : null,
                'next_session' => $next?->scheduled_at?->toIso8601String(),
                'last_workout' => $a->workoutSessions()->where('status', 'completed')->latest('session_date')->first()?->session_date->toDateString(),
                'week' => array_intersect_key(WeeklyStreak::summary($a), ['goal' => 1, 'done' => 1]),
                'latest_weight' => $a->progressWeights()->orderByDesc('date')->value('weight'),
            ];
        })->values(), 'requests' => $pending->map(fn (Athlete $a) => [
            // Only what the trainer typed: the athlete has not agreed to share anything yet.
            'email' => $a->user?->email,
            'asked_on' => $a->pivot->start_date,
        ])->values()]);
    }

    /** Ask an athlete to become a trainee. The trainer sees nothing until the athlete accepts. */
    public function addTrainee(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email']]);

        $athlete = User::where('email', mb_strtolower($data['email']))->where('role', User::ROLE_ATHLETE)->first()?->athlete;

        if (! $athlete) {
            return response()->json(['message' => 'No athlete account uses this email.'], 404);
        }

        $trainerId = $request->user()->trainer->trainer_id;
        $link = $athlete->trainers()->find($trainerId)?->pivot;

        $problem = match (true) {
            $link?->status === 'active' => 'This athlete is already your trainee.',
            $link?->status === 'pending' => 'You already asked this athlete. Wait for their answer.',
            $link !== null && $link->updated_at?->gt(now()->subDays(7)) => 'This athlete said no recently. You can ask again a week after their answer.',
            default => null,
        };
        if ($problem) {
            return response()->json(['message' => $problem], 422);
        }

        $athlete->trainers()->syncWithoutDetaching([$trainerId => [
            'status' => 'pending',
            'start_date' => now(config('fitsync.timezone'))->toDateString(),
        ]]);

        Notifier::send($athlete->user_id, 'A trainer wants to add you', "{$request->user()->name} asks to see your progress. Accept or decline.", 'plan', '/dashboard');

        return response()->json(['message' => 'Request sent. The athlete has to accept it first.'], 201);
    }

    /** FR 16: one trainee's plans, adherence and body-measurement charts. */
    public function trainee(Request $request, string $athleteId, WorkoutLogger $logger): JsonResponse
    {
        $trainer = $request->user()->trainer;
        $athlete = $trainer->trainee($athleteId);

        $plans = $athlete->trainingPlans()
            ->where('trainer_id', $trainer->trainer_id)
            ->with(['exercises.exercise', 'athlete.user', 'trainer.user'])
            ->latest('start_date')
            ->get();

        return response()->json(['data' => [
            'athlete' => $athlete->toClientArray(withHealth: true),
            'plans' => $plans->map(fn (TrainingPlan $p) => $p->toApiArray() + [
                'adherence_7d' => TrainingStats::adherence($p, 7),
                'adherence_30d' => TrainingStats::adherence($p, 30),
            ])->values(),
            'weights' => $athlete->progressWeights()->orderBy('date')->get(['date', 'weight']),
            'goal_weight' => $athlete->progressGoal?->goal_weight,
            'measurements' => $athlete->progressMeasurements()->orderBy('date')->get(['date', 'chest', 'waist', 'hips', 'arm', 'thigh']),
            'workout_sessions' => $athlete->workoutSessions()->latest('session_date')->limit(30)->get(),
            'training' => $logger->stats($athlete),
            'records' => $logger->recordBoard($athlete),
            'daily_completion' => $plans->first() ? TrainingStats::dailyCompletion($plans->first(), 14) : [],
        ]]);
    }

    /** A trainee's logged workouts, newest first. */
    public function workouts(Request $request, string $athleteId): JsonResponse
    {
        $page = $request->user()->trainer->trainee($athleteId)->workoutSessions()
            ->with(['plan', 'exercises.sets'])
            ->withCount('comments')
            ->latest('session_date')
            ->latest('session_id')
            ->paginate(5);

        return response()->json([
            'data' => collect($page->items())->map(fn (WorkoutSession $s) => $s->toSummaryArray() + ['comments_count' => $s->comments_count]),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    /** One workout with every set and its comments. */
    public function workout(Request $request, string $athleteId, string $id): JsonResponse
    {
        $athlete = $request->user()->trainer->trainee($athleteId);
        $session = $athlete->workoutSessions()->with(['plan', 'exercises.sets', 'exercises.exercise', 'comments.user'])->findOrFail($id);

        return response()->json(['data' => $session->toDetailArray() + [
            'athlete_name' => $athlete->user->name,
            'comments' => $session->commentList(),
            'can_comment' => true,
        ]]);
    }

    public function exerciseHistory(Request $request, string $athleteId, string $exerciseId, WorkoutLogger $logger): JsonResponse
    {
        $athlete = $request->user()->trainer->trainee($athleteId);

        return response()->json(['data' => $logger->history($athlete, Exercise::findOrFail($exerciseId)) + ['athlete_name' => $athlete->user->name]]);
    }

    public function plans(Request $request): JsonResponse
    {
        $plans = $request->user()->trainer->trainingPlans()
            ->with(['exercises.exercise', 'athlete.user', 'trainer.user'])
            ->latest('training_plan_id')
            ->get();

        return response()->json(['data' => $plans->map(fn (TrainingPlan $p) => $p->toApiArray())->values()]);
    }

    /** Use case 3: create and publish a program for one athlete. */
    public function storePlan(Request $request): JsonResponse
    {
        $trainer = $request->user()->trainer;
        $data = $this->validatePlan($request, true);
        $athlete = $trainer->trainee((string) $data['athlete_id']);

        $plan = DB::transaction(function () use ($trainer, $athlete, $data) {
            $start = CarbonImmutable::createFromFormat('!Y-m-d', $data['start_date']);

            $plan = TrainingPlan::create([
                'athlete_id' => $athlete->athlete_id,
                'trainer_id' => $trainer->trainer_id,
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'duration_weeks' => $data['duration_weeks'],
                'difficulty' => $data['difficulty'],
                'status' => 'active',
                'start_date' => $start->toDateString(),
                'end_date' => $start->addWeeks($data['duration_weeks'])->subDay()->toDateString(),
            ]);

            $this->syncExercises($plan, $data['exercises']);

            return $plan;
        });

        Notifier::send(
            $athlete->user_id,
            'New training plan',
            "{$request->user()->name} published your new plan \"{$plan->title}\".",
            'plan',
            '/workouts'
        );

        return response()->json([
            'message' => 'Plan saved and published to the athlete.',
            'data' => $plan->fresh(['exercises.exercise', 'athlete.user', 'trainer.user'])->toApiArray(),
        ], 201);
    }

    /** Periodic adjustment of an existing plan (FR 14). */
    public function updatePlan(Request $request, string $planId): JsonResponse
    {
        $trainer = $request->user()->trainer;
        $plan = $trainer->trainingPlans()->findOrFail($planId);
        $trainer->trainee((string) $plan->athlete_id);
        $data = $this->validatePlan($request, false);

        DB::transaction(function () use ($plan, $data) {
            $fields = array_intersect_key($data, array_flip(['title', 'description', 'difficulty', 'status']));

            if (isset($data['start_date']) || isset($data['duration_weeks'])) {
                $start = CarbonImmutable::createFromFormat('!Y-m-d', $data['start_date'] ?? $plan->start_date->format('Y-m-d'));
                $weeks = $data['duration_weeks'] ?? $plan->duration_weeks;
                $fields += [
                    'start_date' => $start->toDateString(),
                    'duration_weeks' => $weeks,
                    'end_date' => $start->addWeeks($weeks)->subDay()->toDateString(),
                ];
            }

            $plan->update($fields);

            if (isset($data['exercises'])) {
                $this->syncExercises($plan, $data['exercises']);
            }
        });

        Notifier::send($plan->athlete->user_id, 'Training plan updated', "Your plan \"{$plan->title}\" was updated by your trainer.", 'plan', '/workouts');

        return response()->json([
            'message' => 'Plan updated.',
            'data' => $plan->fresh(['exercises.exercise', 'athlete.user', 'trainer.user'])->toApiArray(),
        ]);
    }

    public function destroyPlan(Request $request, string $planId): JsonResponse
    {
        $plan = $request->user()->trainer->trainingPlans()->findOrFail($planId);
        $plan->update(['status' => 'archived']);

        return response()->json(['message' => 'Plan archived.']);
    }

    // ------------------------------------------------------------ helpers

    private function validatePlan(Request $request, bool $creating): array
    {
        $req = $creating ? 'required' : 'sometimes';

        // "Prevent saving until the mandatory fields are complete" (use case 3 alternative flow):
        // validation returns every missing field at once.
        return $request->validate([
            'athlete_id' => [$creating ? 'required' : 'prohibited', 'integer'],
            'title' => [$req, 'string', 'max:150'],
            'description' => ['sometimes', 'nullable', 'string', 'max:3000'],
            'duration_weeks' => [$req, 'integer', 'min:1', 'max:52'],
            'difficulty' => [$req, Rule::in(['beginner', 'intermediate', 'advanced'])],
            'start_date' => [$req, 'date_format:Y-m-d'],
            'status' => [$creating ? 'prohibited' : 'sometimes', Rule::in(['active', 'completed', 'archived'])],
            'exercises' => [$req, 'array', 'min:1', 'max:100'],
            'exercises.*.exercise_id' => ['required', 'integer', Rule::exists('exercises', 'exercise_id')],
            'exercises.*.day_of_week' => ['required', 'integer', 'between:1,7'],
            'exercises.*.sets' => ['required', 'integer', 'between:1,50'],
            'exercises.*.reps' => ['required', 'integer', 'between:1,500'],
            'exercises.*.rest_seconds' => ['sometimes', 'integer', 'between:0,900'],
            'exercises.*.target_weight' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:1000'],
            'exercises.*.video_url' => ['sometimes', 'nullable', 'url', 'max:255'],
            'exercises.*.notes' => ['sometimes', 'nullable', 'string', 'max:500'],
            'exercises.*.plan_exercise_id' => ['sometimes', 'nullable', 'integer'],
        ], [
            'exercises.required' => 'Add at least one exercise to the plan.',
        ]);
    }

    /** Keeps the rows the trainer kept (so training logs survive) and replaces the rest. */
    private function syncExercises(TrainingPlan $plan, array $rows): void
    {
        $keepIds = collect($rows)->pluck('plan_exercise_id')->filter()->map(fn ($id) => (int) $id)->all();

        $plan->exercises()->whereNotIn('plan_exercise_id', $keepIds)->delete();

        foreach (array_values($rows) as $i => $row) {
            $values = [
                'exercise_id' => $row['exercise_id'],
                'day_of_week' => $row['day_of_week'],
                'sets' => $row['sets'],
                'reps' => $row['reps'],
                'rest_seconds' => $row['rest_seconds'] ?? 60,
                'target_weight' => $row['target_weight'] ?? null,
                'video_url' => $row['video_url'] ?? null,
                'notes' => $row['notes'] ?? null,
                'sort_order' => $i,
            ];

            $existing = ! empty($row['plan_exercise_id'])
                ? $plan->exercises()->where('plan_exercise_id', $row['plan_exercise_id'])->first()
                : null;

            $existing ? $existing->update($values) : $plan->exercises()->create($values);
        }
    }
}
