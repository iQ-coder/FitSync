<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Exercise;
use App\Models\Routine;
use App\Models\WorkoutSession;
use App\Models\WorkoutSet;
use App\Services\WeeklyStreak;
use App\Services\WorkoutLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Set-by-set workout logging for athletes: workouts, routines, records and history.
 */
class WorkoutController extends Controller
{
    public function __construct(private readonly WorkoutLogger $logger)
    {
    }

    // ------------------------------------------------------------ workouts

    public function index(Request $request): JsonResponse
    {
        $page = $request->user()->athlete->workoutSessions()
            ->with(['plan', 'exercises.sets'])
            ->latest('session_date')
            ->latest('session_id')
            ->paginate(15);

        return response()->json([
            'data' => collect($page->items())->map(fn (WorkoutSession $s) => $s->toSummaryArray()),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $athlete = $request->user()->athlete;
        $data = $request->validate($this->workoutRules($request) + [
            'started_at' => ['required', 'date', 'before_or_equal:now'],
            'finished_at' => ['sometimes', 'nullable', 'date', 'after_or_equal:started_at', 'before_or_equal:'.now()->addMinutes(5)->toIso8601String()],
            'training_plan_id' => ['sometimes', 'nullable', 'integer',
                Rule::exists('training_plans', 'training_plan_id')->where('athlete_id', $athlete->athlete_id)],
            'routine_id' => ['sometimes', 'nullable', 'integer',
                Rule::exists('routines', 'routine_id')->where('athlete_id', $athlete->athlete_id)],
            'exercises.*.plan_exercise_id' => ['sometimes', 'nullable', 'integer'],
            'exercises.*.sets.*.is_completed' => ['sometimes', 'boolean'],
        ]);

        ['session' => $session, 'records' => $records] = $this->logger->record($athlete, $data);

        return response()->json([
            'message' => 'Workout saved.',
            'data' => $session->fresh(['plan', 'exercises.sets', 'exercises.exercise'])->toDetailArray(),
            'records' => $records,
            'weekly_goal_reached' => WeeklyStreak::justReached($athlete, $session),
        ], 201);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $session = $this->session($request, $id)->load('comments.user');

        return response()->json(['data' => $session->toDetailArray() + [
            'comments' => $session->commentList(),
            'can_comment' => $request->user()->athlete->trainers()->wherePivot('status', 'active')->exists(),
        ]]);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $session = $this->session($request, $id);
        $session->update($request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:120'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]));

        return response()->json(['message' => 'Workout updated.', 'data' => $session->toDetailArray()]);
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $this->session($request, $id)->delete();

        return response()->json(['message' => 'Workout deleted.']);
    }

    public function stats(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->logger->stats($request->user()->athlete)]);
    }

    public function saveWeeklyGoal(Request $request): JsonResponse
    {
        $data = $request->validate(['days' => ['required', 'integer', 'between:1,7']]);
        $athlete = $request->user()->athlete;
        WeeklyStreak::setGoal($athlete, (int) $data['days']);

        return response()->json(['message' => 'Weekly goal saved.', 'data' => WeeklyStreak::summary($athlete)]);
    }

    /** GET /workouts/previous?exercise_ids=1,2,3 */
    public function previous(Request $request): JsonResponse
    {
        $data = $request->validate(['exercise_ids' => ['required', 'string', 'regex:/^\d+(,\d+){0,49}$/']]);

        $ids = explode(',', $data['exercise_ids']);

        $previous = $this->logger->previous($request->user()->athlete, $ids);

        return response()->json([
            'data' => array_map(fn ($p) => $p['sets'], $previous),
            'dates' => array_map(fn ($p) => $p['date'], $previous),
            // For the live body map: exercise id => [main muscles, helper muscles]
            'muscles' => Exercise::findMany($ids)->mapWithKeys(fn (Exercise $e) => [$e->exercise_id => $e->muscles]),
        ]);
    }

    public function exerciseHistory(Request $request, string $exerciseId): JsonResponse
    {
        $exercise = Exercise::findOrFail($exerciseId);

        return response()->json(['data' => $this->logger->history($request->user()->athlete, $exercise)]);
    }

    // ------------------------------------------------------------ routines

    public function routines(Request $request): JsonResponse
    {
        $routines = $request->user()->athlete->routines()->with('exercises.exercise')->latest('updated_at')->get();

        return response()->json(['data' => $routines->map(fn (Routine $r) => $r->toApiArray())]);
    }

    public function showRoutine(Request $request, string $id): JsonResponse
    {
        return response()->json(['data' => $this->routine($request, $id)->toApiArray()]);
    }

    public function storeRoutine(Request $request): JsonResponse
    {
        $data = $request->validate($this->routineRules($request));

        $routine = DB::transaction(function () use ($request, $data) {
            $routine = $request->user()->athlete->routines()->create(['title' => $data['title'], 'notes' => $data['notes'] ?? null]);
            $this->syncRoutineExercises($routine, $data['exercises']);

            return $routine;
        });

        return response()->json(['message' => 'Routine saved.', 'data' => $routine->fresh('exercises.exercise')->toApiArray()], 201);
    }

    public function updateRoutine(Request $request, string $id): JsonResponse
    {
        $routine = $this->routine($request, $id);
        $data = $request->validate($this->routineRules($request));

        DB::transaction(function () use ($routine, $data) {
            $routine->update(['title' => $data['title'], 'notes' => $data['notes'] ?? null]);
            $routine->exercises()->delete();
            $this->syncRoutineExercises($routine, $data['exercises']);
            $routine->touch();
        });

        return response()->json(['message' => 'Routine saved.', 'data' => $routine->fresh('exercises.exercise')->toApiArray()]);
    }

    public function destroyRoutine(Request $request, string $id): JsonResponse
    {
        $this->routine($request, $id)->delete();

        return response()->json(['message' => 'Routine deleted.']);
    }

    // ------------------------------------------------------------ helpers

    private function syncRoutineExercises(Routine $routine, array $exercises): void
    {
        foreach (array_values($exercises) as $i => $e) {
            $routine->exercises()->create([
                'exercise_id' => $e['exercise_id'],
                'sort_order' => $i,
                'rest_seconds' => $e['rest_seconds'] ?? 90,
                'superset_group' => $e['superset_group'] ?? null,
                'notes' => $e['notes'] ?? null,
                'sets' => array_map(fn ($s) => [
                    'set_type' => $s['set_type'] ?? 'normal',
                    'weight_kg' => $s['weight_kg'] ?? null,
                    'reps' => $s['reps'] ?? null,
                    'duration_seconds' => $s['duration_seconds'] ?? null,
                    'distance_km' => $s['distance_km'] ?? null,
                ], array_values($e['sets'])),
            ]);
        }
    }

    /** Exercises: built-in ones, or custom ones made by one of the athlete's trainers. */
    private function exerciseRule(Request $request)
    {
        $trainerIds = $request->user()->athlete->trainingPlans()->whereNotNull('trainer_id')->pluck('trainer_id')->unique()->all();

        return Rule::exists('exercises', 'exercise_id')->where(fn ($q) => $q
            ->whereNull('created_by_trainer_id')
            ->orWhereIn('created_by_trainer_id', $trainerIds));
    }

    /** Shared by workouts and routines. */
    private function setRules(): array
    {
        return [
            'exercises.*.sets' => ['required', 'array', 'min:1', 'max:30'],
            'exercises.*.sets.*.set_type' => ['sometimes', Rule::in(WorkoutSet::TYPES)],
            'exercises.*.sets.*.weight_kg' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:1000'],
            'exercises.*.sets.*.reps' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:1000'],
            'exercises.*.sets.*.duration_seconds' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:86400'],
            'exercises.*.sets.*.distance_km' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:500'],
            'exercises.*.sets.*.rpe' => ['sometimes', 'nullable', 'numeric', 'between:1,10'],
            'exercises.*.rest_seconds' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:900'],
            'exercises.*.superset_group' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:50'],
            'exercises.*.notes' => ['sometimes', 'nullable', 'string', 'max:500'],
        ];
    }

    private function workoutRules(Request $request): array
    {
        return [
            'title' => ['sometimes', 'nullable', 'string', 'max:120'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'exercises' => ['required', 'array', 'min:1', 'max:40'],
            'exercises.*.exercise_id' => ['required', 'integer', $this->exerciseRule($request)],
        ] + $this->setRules();
    }

    private function routineRules(Request $request): array
    {
        return [
            'title' => ['required', 'string', 'max:120'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'exercises' => ['required', 'array', 'min:1', 'max:40'],
            'exercises.*.exercise_id' => ['required', 'integer', $this->exerciseRule($request)],
        ] + $this->setRules();
    }

    private function session(Request $request, string $id): WorkoutSession
    {
        return $request->user()->athlete->workoutSessions()
            ->with(['plan', 'exercises.sets', 'exercises.exercise'])
            ->findOrFail($id);
    }

    private function routine(Request $request, string $id): Routine
    {
        return $request->user()->athlete->routines()->with('exercises.exercise')->findOrFail($id);
    }
}
