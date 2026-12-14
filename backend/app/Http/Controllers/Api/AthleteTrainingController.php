<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\TrainingLog;
use App\Models\TrainingPlan;
use App\Models\TrainingPlanExercise;
use App\Services\TrainingStats;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** FR 5: the athlete views their training plan and logs daily adherence. */
class AthleteTrainingController extends Controller
{
    public function plans(Request $request): JsonResponse
    {
        $plans = $request->user()->athlete->trainingPlans()
            ->where('status', '!=', 'archived')
            ->with(['exercises.exercise', 'trainer.user', 'athlete.user'])
            ->latest('start_date')
            ->get();

        return response()->json(['data' => $plans->map(fn (TrainingPlan $p) => $p->toApiArray() + [
            'adherence_7d' => TrainingStats::adherence($p, 7),
        ])->values()]);
    }

    /** Exercises scheduled for one day, with their completion status. */
    public function day(Request $request, string $planId): JsonResponse
    {
        $data = $request->validate(['date' => ['sometimes', 'date_format:Y-m-d']]);
        $plan = $this->plan($request, $planId);

        $tz = config('fitsync.timezone');
        $date = CarbonImmutable::createFromFormat('!Y-m-d', $data['date'] ?? now($tz)->toDateString(), $tz);
        $inPlan = TrainingStats::inPlan($plan, $date->toDateString());

        $exercises = $inPlan
            ? $plan->exercises->where('day_of_week', $date->dayOfWeekIso)->values()
            : collect();

        $logs = TrainingLog::whereIn('plan_exercise_id', $exercises->pluck('plan_exercise_id'))
            ->whereDate('completed_date', $date->toDateString())
            ->get()
            ->keyBy('plan_exercise_id');

        return response()->json([
            'date' => $date->toDateString(),
            'in_plan' => $inPlan,
            'data' => $exercises->map(fn (TrainingPlanExercise $e) => $e->toApiArray() + [
                'log' => $logs[$e->plan_exercise_id] ?? null,
            ])->values(),
            'daily_completion' => TrainingStats::dailyCompletion($plan, 14),
        ]);
    }

    public function log(Request $request): JsonResponse
    {
        $data = $request->validate([
            'plan_exercise_id' => ['required', 'integer'],
            'completed_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.now(config('fitsync.timezone'))->toDateString()],
            'is_completed' => ['required', 'boolean'],
            'actual_weight' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:1000'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);

        $athlete = $request->user()->athlete;

        $exercise = TrainingPlanExercise::whereIn(
            'training_plan_id',
            $athlete->trainingPlans()->select('training_plan_id')
        )->findOrFail($data['plan_exercise_id']);

        $log = TrainingLog::updateOrCreate(
            ['plan_exercise_id' => $exercise->plan_exercise_id, 'completed_date' => $data['completed_date']],
            [
                'athlete_id' => $athlete->athlete_id,
                'is_completed' => $data['is_completed'],
                'actual_weight' => $data['actual_weight'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]
        );

        return response()->json(['message' => 'Saved.', 'data' => $log]);
    }

    public function sessions(Request $request): JsonResponse
    {
        return response()->json([
            'data' => $request->user()->athlete->workoutSessions()->with('plan')->latest('session_date')->limit(60)->get(),
        ]);
    }

    public function storeSession(Request $request): JsonResponse
    {
        $athlete = $request->user()->athlete;

        $data = $request->validate([
            'training_plan_id' => ['sometimes', 'nullable', 'integer',
                Rule::exists('training_plans', 'training_plan_id')->where('athlete_id', $athlete->athlete_id)],
            'session_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.now(config('fitsync.timezone'))->toDateString()],
            'duration_minutes' => ['required', 'integer', 'between:1,600'],
            'status' => ['sometimes', Rule::in(['completed', 'skipped'])],
            'notes' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ]);

        $session = $athlete->workoutSessions()->create($data + ['status' => 'completed']);

        return response()->json(['message' => 'Workout logged.', 'data' => $session], 201);
    }

    private function plan(Request $request, string $planId): TrainingPlan
    {
        return $request->user()->athlete->trainingPlans()->with('exercises.exercise')->findOrFail($planId);
    }
}
