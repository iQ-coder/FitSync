<?php

namespace App\Services;

use App\Models\Athlete;
use App\Models\Exercise;
use App\Models\TrainingLog;
use App\Models\TrainingPlanExercise;
use App\Models\WorkoutExercise;
use App\Models\WorkoutSession;
use App\Models\WorkoutSet;
use App\Support\Muscles;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Saves set-by-set workouts and works out totals and personal records.
 *
 * Tracking types (exercises.tracking):
 *   weight_reps   - kg x reps (bench press)
 *   reps          - reps, optional added kg (pull-up)
 *   duration      - seconds (plank)
 *   distance_time - km + seconds (treadmill run)
 */
class WorkoutLogger
{
    public const TRACKING = ['weight_reps', 'reps', 'duration', 'distance_time'];

    /** Records checked per tracking type. */
    private const METRICS = [
        'weight_reps' => ['weight', 'one_rm', 'volume'],
        'reps' => ['reps'],
        'duration' => ['duration'],
        'distance_time' => ['distance'],
    ];

    /** Estimated one-rep max (Epley). Above 12 reps the estimate is unreliable, so it is not counted. */
    public static function oneRepMax(?float $weight, ?int $reps): float
    {
        if (! $weight || ! $reps || $reps < 1 || $reps > 12) {
            return 0.0;
        }

        return $reps === 1 ? $weight : $weight * (1 + $reps / 30);
    }

    public static function metricValue(string $metric, WorkoutSet $set): float
    {
        return match ($metric) {
            'weight' => (float) $set->weight_kg,
            'one_rm' => self::oneRepMax($set->weight_kg, $set->reps),
            'volume' => (float) $set->weight_kg * (int) $set->reps,
            'reps' => (float) $set->reps,
            'duration' => (float) $set->duration_seconds,
            'distance' => (float) $set->distance_km,
            default => 0.0,
        };
    }

    /**
     * Best values over a list of sets (warm-ups excluded), keyed by metric.
     */
    public static function bests(Collection $sets, string $tracking): array
    {
        $working = $sets->reject(fn (WorkoutSet $s) => $s->set_type === 'warmup');
        $out = [];
        foreach (self::METRICS[$tracking] ?? [] as $metric) {
            $out[$metric] = round((float) $working->max(fn (WorkoutSet $s) => self::metricValue($metric, $s)), 2);
        }

        return $out;
    }

    /**
     * @return array{session: WorkoutSession, records: array}
     */
    public function record(Athlete $athlete, array $data): array
    {
        return DB::transaction(function () use ($athlete, $data) {
            $tz = config('fitsync.timezone');
            $started = CarbonImmutable::parse($data['started_at']);
            $finished = isset($data['finished_at']) ? CarbonImmutable::parse($data['finished_at']) : CarbonImmutable::now();
            $seconds = (int) min(max(0, $started->diffInSeconds($finished, false)), 24 * 3600);

            $catalog = Exercise::whereIn('exercise_id', collect($data['exercises'])->pluck('exercise_id'))->get()->keyBy('exercise_id');

            $session = $athlete->workoutSessions()->create([
                'training_plan_id' => $data['training_plan_id'] ?? null,
                'routine_id' => $data['routine_id'] ?? null,
                'title' => trim((string) ($data['title'] ?? '')) ?: 'Workout',
                'session_date' => $started->setTimezone($tz)->toDateString(),
                'started_at' => $started,
                'finished_at' => $finished,
                'duration_seconds' => $seconds,
                'duration_minutes' => max(1, (int) ceil($seconds / 60)),
                'status' => 'completed',
                'notes' => $data['notes'] ?? null,
            ]);

            $volume = 0.0;
            $setsCount = 0;
            $records = [];

            foreach (array_values($data['exercises']) as $order => $item) {
                $sets = collect($item['sets'])->filter(fn ($s) => $s['is_completed'] ?? true)->values();
                if ($sets->isEmpty()) {
                    continue; // Exercises with no completed set are not saved.
                }

                $exercise = $catalog[$item['exercise_id']];
                $tracking = $exercise->tracking ?: 'weight_reps';
                $previous = $this->previousBests($athlete, $exercise->exercise_id, $tracking);

                $workoutExercise = $session->exercises()->create([
                    'exercise_id' => $exercise->exercise_id,
                    'exercise_name' => $exercise->name,
                    'tracking' => $tracking,
                    'plan_exercise_id' => $item['plan_exercise_id'] ?? null,
                    'sort_order' => $order,
                    'rest_seconds' => $item['rest_seconds'] ?? null,
                    'superset_group' => $item['superset_group'] ?? null,
                    'notes' => $item['notes'] ?? null,
                ]);

                $created = $sets->map(fn (array $s, int $i) => $workoutExercise->sets()->create(
                    $this->setFields($s, $tracking) + ['sort_order' => $i]
                ));

                $setsCount += $created->count();
                $volume += $created->sum(fn (WorkoutSet $s) => (float) $s->weight_kg * (int) $s->reps);

                if ($previous !== null) {
                    $records = array_merge($records, $this->markRecords($exercise, $tracking, $created, $previous));
                }

                $this->logPlanExercise($athlete, $item, $session, $created);
            }

            if ($setsCount === 0) {
                throw ValidationException::withMessages([
                    'exercises' => ['Complete at least one set before finishing the workout.'],
                ]);
            }

            $session->update([
                'volume_kg' => round($volume, 2),
                'sets_count' => $setsCount,
                'records_count' => count($records),
            ]);

            return ['session' => $session, 'records' => $records];
        });
    }

    /** Only the fields that make sense for the exercise's tracking type are kept. */
    private function setFields(array $s, string $tracking): array
    {
        $num = fn ($key) => isset($s[$key]) && $s[$key] !== '' ? $s[$key] : null;

        return [
            'set_type' => in_array($s['set_type'] ?? 'normal', WorkoutSet::TYPES, true) ? ($s['set_type'] ?? 'normal') : 'normal',
            'weight_kg' => in_array($tracking, ['weight_reps', 'reps'], true) ? $num('weight_kg') : null,
            'reps' => in_array($tracking, ['weight_reps', 'reps'], true) ? $num('reps') : null,
            'duration_seconds' => in_array($tracking, ['duration', 'distance_time'], true) ? $num('duration_seconds') : null,
            'distance_km' => $tracking === 'distance_time' ? $num('distance_km') : null,
            'rpe' => $num('rpe'),
        ];
    }

    /**
     * Best values from all earlier workouts, or null when the exercise was never
     * logged before (the first time is not counted as a record).
     */
    private function previousBests(Athlete $athlete, int $exerciseId, string $tracking): ?array
    {
        $sets = $this->setsQuery($athlete, $exerciseId)->get();

        return $sets->isEmpty() ? null : self::bests($sets, $tracking);
    }

    private function markRecords(Exercise $exercise, string $tracking, Collection $created, array $previous): array
    {
        $records = [];
        foreach (self::METRICS[$tracking] ?? [] as $metric) {
            $best = $created
                ->reject(fn (WorkoutSet $s) => $s->set_type === 'warmup')
                ->sortByDesc(fn (WorkoutSet $s) => self::metricValue($metric, $s))
                ->first();

            $value = $best ? round(self::metricValue($metric, $best), 2) : 0.0;
            if ($value > 0 && $value > ($previous[$metric] ?? 0)) {
                $best->forceFill(['is_record' => true])->save();
                $records[] = [
                    'exercise_id' => $exercise->exercise_id,
                    'exercise_name' => $exercise->name,
                    'metric' => $metric,
                    'value' => $value,
                    'previous' => $previous[$metric] ?? null,
                ];
            }
        }

        return $records;
    }

    /** Keeps the trainer's plan adherence up to date when the workout came from the plan. */
    private function logPlanExercise(Athlete $athlete, array $item, WorkoutSession $session, Collection $sets): void
    {
        if (empty($item['plan_exercise_id'])) {
            return;
        }

        $planExercise = TrainingPlanExercise::whereIn('training_plan_id', $athlete->trainingPlans()->select('training_plan_id'))
            ->find($item['plan_exercise_id']);
        if (! $planExercise) {
            return;
        }

        $heaviest = $sets->max(fn (WorkoutSet $s) => (float) $s->weight_kg);

        TrainingLog::updateOrCreate(
            ['plan_exercise_id' => $planExercise->plan_exercise_id, 'completed_date' => $session->session_date->toDateString()],
            ['athlete_id' => $athlete->athlete_id, 'is_completed' => true, 'actual_weight' => $heaviest ?: null]
        );
    }

    /** All logged sets of one exercise for one athlete. */
    public function setsQuery(Athlete $athlete, int $exerciseId)
    {
        return WorkoutSet::query()
            ->whereHas('workoutExercise', fn ($q) => $q
                ->where('exercise_id', $exerciseId)
                ->whereHas('session', fn ($s) => $s->where('athlete_id', $athlete->athlete_id)));
    }

    /**
     * The sets from the latest workout that included each exercise
     * (the "previous" column while logging), and its date.
     *
     * @return array<int, array{date: ?string, sets: array}>
     */
    public function previous(Athlete $athlete, array $exerciseIds): array
    {
        $out = [];
        foreach (array_unique(array_map('intval', $exerciseIds)) as $id) {
            $latest = WorkoutExercise::where('exercise_id', $id)
                ->whereHas('session', fn ($q) => $q->where('athlete_id', $athlete->athlete_id))
                ->with(['sets', 'session'])
                ->orderByDesc('session_id')
                ->first();

            $out[$id] = [
                'date' => $latest?->session->session_date->toDateString(),
                'sets' => $latest ? $latest->sets->map(fn (WorkoutSet $s) => $s->toApiArray())->values()->all() : [],
            ];
        }

        return $out;
    }

    /**
     * Per-exercise progress: records, one point per workout for charts, and recent sessions.
     */
    public function history(Athlete $athlete, Exercise $exercise): array
    {
        $tracking = $exercise->tracking ?: 'weight_reps';

        $entries = WorkoutExercise::where('exercise_id', $exercise->exercise_id)
            ->whereHas('session', fn ($q) => $q->where('athlete_id', $athlete->athlete_id))
            ->with(['sets', 'session'])
            ->get()
            ->sortBy(fn (WorkoutExercise $e) => [$e->session->session_date->toDateString(), $e->session_id])
            ->values();

        $all = $entries->flatMap(fn (WorkoutExercise $e) => $e->sets);

        return [
            'exercise' => [
                'exercise_id' => $exercise->exercise_id,
                'name' => $exercise->name,
                'muscle_group' => $exercise->muscle_group,
                'equipment' => $exercise->equipment,
                'tracking' => $tracking,
                'instructions' => $exercise->instructions,
                'video_url' => $exercise->video_url,
                'muscles' => $exercise->muscles,
            ],
            'records' => $all->isEmpty() ? null : self::bests($all, $tracking) + [
                'best_set' => $this->bestSetLabel($all, $tracking),
                'total_sets' => $all->count(),
                'total_reps' => (int) $all->sum('reps'),
                'total_volume' => round($all->sum(fn (WorkoutSet $s) => (float) $s->weight_kg * (int) $s->reps), 2),
            ],
            'chart' => $entries->map(fn (WorkoutExercise $e) => ['date' => $e->session->session_date->toDateString()]
                + self::bests($e->sets, $tracking)
                + ['session_volume' => round($e->sets->sum(fn (WorkoutSet $s) => (float) $s->weight_kg * (int) $s->reps), 2)]
            )->values(),
            'sessions' => $entries->reverse()->take(30)->map(fn (WorkoutExercise $e) => [
                'session_id' => $e->session_id,
                'title' => $e->session->title,
                'date' => $e->session->session_date->toDateString(),
                'sets' => $e->sets->map(fn (WorkoutSet $s) => $s->toApiArray())->values(),
            ])->values(),
        ];
    }

    /**
     * The best set of every exercise the athlete has logged, latest trained first.
     */
    public function recordBoard(Athlete $athlete): array
    {
        return WorkoutExercise::whereNotNull('exercise_id')
            ->whereHas('session', fn ($q) => $q->where('athlete_id', $athlete->athlete_id))
            ->with(['sets', 'session', 'exercise'])
            ->get()
            ->groupBy('exercise_id')
            ->map(function (Collection $entries) {
                $exercise = $entries->first()->exercise;
                $tracking = $exercise->tracking ?: 'weight_reps';
                $best = $this->bestSetLabel($entries->flatMap(fn (WorkoutExercise $e) => $e->sets), $tracking);
                if (! $best) {
                    return null; // only warm-ups so far
                }
                $dates = $entries->map(fn (WorkoutExercise $e) => $e->session->session_date->toDateString());

                return [
                    'exercise_id' => $exercise->exercise_id,
                    'name' => $exercise->name,
                    'tracking' => $tracking,
                    'best_set' => $best,
                    'best_date' => $entries->first(fn (WorkoutExercise $e) => $e->sets->contains('set_id', $best['set_id']))->session->session_date->toDateString(),
                    'last_date' => $dates->max(),
                    'workouts' => $entries->count(),
                ];
            })
            ->filter()
            ->sortByDesc('last_date')
            ->values()
            ->all();
    }

    private function bestSetLabel(Collection $sets, string $tracking): ?array
    {
        // Lifts: highest estimated 1RM, then heaviest, then most reps. Others: their main metric.
        $metrics = $tracking === 'weight_reps' ? ['one_rm', 'weight', 'reps'] : [self::METRICS[$tracking][0] ?? 'reps'];
        $best = $sets->reject(fn (WorkoutSet $s) => $s->set_type === 'warmup')
            ->sortByDesc(fn (WorkoutSet $s) => array_map(fn ($m) => self::metricValue($m, $s), $metrics))
            ->first();

        return $best?->toApiArray();
    }

    /**
     * Weekly totals for the last 12 weeks, weekly goal and streak, and muscles trained (today, last workout, 7 and 30 days).
     */
    public function stats(Athlete $athlete): array
    {
        $tz = config('fitsync.timezone');
        $thisWeek = CarbonImmutable::now($tz)->startOfWeek();
        $from = $thisWeek->subWeeks(11);

        $sessions = $athlete->workoutSessions()
            ->where('status', 'completed')
            ->whereDate('session_date', '>=', $from->toDateString())
            ->get();

        $weeks = collect(range(0, 11))->map(function (int $i) use ($from, $sessions) {
            $start = $from->addWeeks($i);
            $inWeek = $sessions->filter(fn (WorkoutSession $s) => $s->session_date->betweenIncluded($start->startOfDay(), $start->addDays(6)->endOfDay()));

            return [
                'week_start' => $start->toDateString(),
                'workouts' => $inWeek->count(),
                'volume_kg' => round($inWeek->sum('volume_kg'), 2),
                'duration_seconds' => (int) $inWeek->sum(fn (WorkoutSession $s) => $s->duration_seconds ?? $s->duration_minutes * 60),
            ];
        });

        $today = CarbonImmutable::now($tz);
        $last30 = $this->trainedSets($athlete, $today->subDays(29));
        $last = $athlete->workoutSessions()
            ->where('status', 'completed')
            ->whereHas('exercises')
            ->latest('session_date')->latest('session_id')
            ->first();

        $groups = $last30->groupBy('group')
            ->map(fn ($rows, $group) => ['muscle_group' => $group, 'sets' => $rows->sum('sets')])
            ->sortByDesc('sets');

        return [
            'weeks' => $weeks->values(),
            'weekly' => WeeklyStreak::summary($athlete),
            'total_workouts' => $athlete->workoutSessions()->where('status', 'completed')->count(),
            'muscle_split_30d' => $groups->values(),
            'muscles' => [
                'today' => Muscles::tally($this->trainedSets($athlete, $today)),
                'last' => $last ? Muscles::tally($this->trainedSets($athlete, null, $last->session_id)) : [],
                'week' => Muscles::tally($this->trainedSets($athlete, $today->subDays(6))),
                'month' => Muscles::tally($last30),
            ],
            'last_workout' => $last ? [
                'session_id' => $last->session_id,
                'title' => $last->title,
                'session_date' => $last->session_date->toDateString(),
            ] : null,
        ];
    }

    /** Working sets per exercise, since a day or in one workout. */
    private function trainedSets(Athlete $athlete, ?CarbonImmutable $since, ?int $sessionId = null): Collection
    {
        return WorkoutSet::query()
            ->join('workout_exercises', 'workout_exercises.workout_exercise_id', '=', 'workout_sets.workout_exercise_id')
            ->join('workout_sessions', 'workout_sessions.session_id', '=', 'workout_exercises.session_id')
            ->join('exercises', 'exercises.exercise_id', '=', 'workout_exercises.exercise_id')
            ->where('workout_sessions.athlete_id', $athlete->athlete_id)
            ->where('workout_sets.set_type', '!=', 'warmup')
            ->when($since, fn ($q) => $q->whereDate('workout_sessions.session_date', '>=', $since->toDateString()))
            ->when($sessionId, fn ($q) => $q->where('workout_sessions.session_id', $sessionId))
            ->groupBy('exercises.name', 'exercises.muscle_group')
            ->select('exercises.name', 'exercises.muscle_group', DB::raw('COUNT(*) as sets'))
            ->get()
            ->map(fn ($r) => ['name' => $r->name, 'group' => $r->muscle_group, 'sets' => (int) $r->sets])
            ->toBase();
    }
}
