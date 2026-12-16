<?php

namespace App\Services;

use App\Models\Athlete;
use App\Models\Exercise;
use App\Models\Food;
use App\Models\ProgressWeight;
use App\Models\Routine;
use App\Models\TrainingLog;
use App\Models\TrainingPlan;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Realistic activity for the two demo athletes: ten weeks of workouts with
 * steady progress, saved routines, the trainer's plan, two weeks of meals and a weight trend.
 * Everything is dated relative to today, and nothing is random, so every
 * demo looks the same. Other accounts are never touched.
 */
class DemoActivity
{
    public const ATHLETE = 'athlete@example.test';

    public const OTHER = 'other@example.test';

    public const PLAN = 'Beginner Strength - 3 days/week';

    public const NUTRITION_PLAN = 'Lean Bulk - Month 1';

    /** Trainer's plan: [day of week, exercise, sets, reps, rest seconds, target kg] */
    private const PLAN_ROWS = [
        // Every day of the week has something, so "today" is never empty in a demo.
        [1, 'Goblet Squat', 3, 12, 90, 16], [1, 'Push-up', 3, 10, 60, null], [1, 'Seated Cable Row', 3, 12, 60, 35],
        [2, 'Treadmill Run', 1, 20, 0, null], [2, 'Plank', 3, 40, 45, null],
        [3, 'Romanian Deadlift', 3, 10, 90, 40], [3, 'Overhead Press', 3, 8, 90, 25], [3, 'Lat Pulldown', 3, 12, 60, 40],
        [4, 'Jump Rope', 5, 60, 30, null], [4, 'Dead Bug', 3, 12, 45, null],
        [5, 'Barbell Back Squat', 4, 8, 120, 50], [5, 'Barbell Bench Press', 4, 8, 120, 45], [5, 'Barbell Curl', 3, 12, 60, 15],
        [6, 'Walking Lunge', 3, 12, 60, null], [6, 'Face Pull', 3, 15, 45, 15],
        [7, 'Stationary Bike Intervals', 1, 8, 0, null],
    ];

    /** title => [exercise, rest seconds, sets, reps or seconds, start kg, end kg] */
    private const OMAR = [
        'Push day' => [
            ['Barbell Bench Press', 120, 4, 8, 32.5, 50], ['Overhead Press', 90, 3, 8, 17.5, 27.5],
            ['Incline Dumbbell Press', 90, 3, 10, 10, 16], ['Dumbbell Lateral Raise', 60, 3, 12, 4, 8],
            ['Triceps Rope Pushdown', 60, 3, 12, 12.5, 22.5],
        ],
        'Pull day' => [
            ['Lat Pulldown', 90, 4, 10, 30, 47.5], ['Seated Cable Row', 90, 3, 10, 27.5, 42.5],
            ['Face Pull', 60, 3, 15, 10, 17.5], ['Barbell Curl', 60, 3, 10, 12.5, 22.5],
            ['Hanging Knee Raise', 60, 3, 10, null, null],
        ],
        'Leg day' => [
            ['Barbell Back Squat', 150, 4, 8, 35, 60], ['Romanian Deadlift', 120, 3, 10, 30, 50],
            ['Leg Press', 90, 3, 12, 60, 110], ['Standing Calf Raise', 60, 3, 15, 30, 50],
            ['Plank', 45, 3, 45, null, null],
        ],
    ];

    private const LINA = [
        'Lower body' => [
            ['Goblet Squat', 90, 3, 12, 6, 14], ['Hip Thrust', 90, 3, 10, 20, 45],
            ['Walking Lunge', 60, 3, 12, null, null], ['Lying Leg Curl', 60, 3, 12, 10, 20],
        ],
        'Upper body' => [
            ['Lat Pulldown', 90, 3, 12, 15, 27.5], ['Dumbbell Bench Press', 90, 3, 10, 5, 10],
            ['Dumbbell Lateral Raise', 60, 3, 12, 2, 5], ['Dead Bug', 45, 3, 12, null, null],
        ],
    ];

    /** Meals per day type: [meal, time, food, grams] */
    private const MEALS = [
        [
            ['breakfast', '08:10', 'Oats (dry)', 80], ['breakfast', '08:10', 'New Park Full Fat Milk', 250], ['breakfast', '08:10', 'Banana', 120],
            ['lunch', '14:15', 'Chicken Breast', 200], ['lunch', '14:15', 'White Rice (cooked)', 300], ['lunch', '14:15', 'Olive Oil', 10],
            ['snack', '17:00', 'Greek yogurt (plain, nonfat)', 200], ['snack', '17:00', 'Almonds', 30],
            ['dinner', '21:00', 'Eggs', 150], ['dinner', '21:00', 'Pita bread', 120], ['dinner', '21:00', 'New Park Labneh', 60],
        ],
        [
            ['breakfast', '08:30', 'Eggs', 150], ['breakfast', '08:30', 'Pita bread', 120], ['breakfast', '08:30', 'Hawa Al Sham Processed Cheese', 30],
            ['lunch', '14:30', 'Beef (lean)', 180], ['lunch', '14:30', 'Potato', 350], ['lunch', '14:30', 'Olive Oil', 12],
            ['snack', '17:20', 'Banana', 120], ['snack', '17:20', 'New Park Chocolate Milk', 170],
            ['dinner', '21:15', 'Lentils (cooked)', 300], ['dinner', '21:15', 'Hummus', 100], ['dinner', '21:15', 'Pita bread', 120],
        ],
        [
            ['breakfast', '08:00', 'Oats (dry)', 90], ['breakfast', '08:00', 'New Park Full Fat Milk', 250], ['breakfast', '08:00', 'Honey', 20],
            ['lunch', '14:00', 'Chicken Thigh', 200], ['lunch', '14:00', 'Pasta (cooked)', 320],
            ['snack', '17:10', 'Apple', 180], ['snack', '17:10', 'Almonds', 35],
            ['dinner', '20:45', 'Tuna', 160], ['dinner', '20:45', 'Pita bread', 150], ['dinner', '20:45', 'New Park Ayran', 200],
        ],
    ];

    public function __construct(private WorkoutLogger $logger) {}

    /** Clears and rebuilds the demo athletes' activity. Returns the number of workouts created. */
    public function rebuild(): int
    {
        if (! app()->environment('local', 'testing', 'demo')) {
            throw new \RuntimeException('Demo data is restricted to local/testing.');
        }

        $omar = $this->athlete(self::ATHLETE);
        $lina = $this->athlete(self::OTHER);

        return DB::transaction(function () use ($omar, $lina) {
            $count = 0;
            if ($omar) {
                $this->clear($omar);
                $this->plans($omar);
                $count += $this->workouts($omar, self::OMAR, [1, 3, 5], 18, 10, true);
                $this->weeklyGoal($omar, 3);
                $this->meals($omar);
                $this->water($omar);
                $this->weights($omar, 72.0, 0.35, 78);
            }
            if ($lina) {
                $this->clear($lina);
                $count += $this->workouts($lina, self::LINA, [2, 6], 8, 8, false);
                $this->weeklyGoal($lina, 2);
                $this->weights($lina, 68.4, -0.4, 62);
            }

            return $count;
        });
    }

    private function athlete(string $email): ?Athlete
    {
        return User::where('email', $email)->first()?->athlete;
    }

    private function clear(Athlete $athlete): void
    {
        $athlete->workoutSessions()->delete(); // exercises and sets go with it
        Routine::where('athlete_id', $athlete->athlete_id)->delete();
        TrainingLog::where('athlete_id', $athlete->athlete_id)->delete();
        $athlete->mealLogs()->delete();
        $athlete->weeklyGoals()->delete();
        $athlete->waterLogs()->delete();
        ProgressWeight::where('athlete_id', $athlete->athlete_id)->delete();
    }

    private function weeklyGoal(Athlete $athlete, int $days): void
    {
        $week = CarbonImmutable::now(config('fitsync.timezone'))->startOfWeek(CarbonImmutable::MONDAY)->subWeeks(11);
        $athlete->weeklyGoals()->create(['from_week' => $week->toDateString(), 'days' => $days]);
    }

    /** The trainer's plan as first published, and both plans dated so they are running today. */
    private function plans(Athlete $athlete): void
    {
        $today = CarbonImmutable::now(config('fitsync.timezone'))->startOfDay();
        $ids = Exercise::whereNull('created_by_trainer_id')->pluck('exercise_id', 'name');

        $plan = $athlete->trainingPlans()->where('title', self::PLAN)->first();
        if ($plan) {
            $plan->update([
                'status' => 'active',
                'start_date' => $today->subDays(14)->toDateString(),
                'end_date' => $today->subDays(14)->addWeeks(8)->subDay()->toDateString(),
            ]);
            $plan->exercises()->delete();
            foreach (self::PLAN_ROWS as $i => [$day, $name, $sets, $reps, $rest, $weight]) {
                $plan->exercises()->create(['exercise_id' => $ids[$name], 'day_of_week' => $day, 'sets' => $sets, 'reps' => $reps,
                    'rest_seconds' => $rest, 'target_weight' => $weight, 'sort_order' => $i]);
            }
        }

        $athlete->nutritionPlans()->where('title', self::NUTRITION_PLAN)->update([
            'start_date' => $today->subDays(7)->toDateString(),
            'end_date' => $today->subDays(7)->addMonth()->subDay()->toDateString(),
        ]);
    }

    /** Workouts on the given weekdays until yesterday, so today is free for a live demo. */
    private function workouts(Athlete $athlete, array $program, array $weekdays, int $hour, int $weeks, bool $followsPlan): int
    {
        $today = CarbonImmutable::now(config('fitsync.timezone'))->startOfDay();
        $ids = Exercise::whereNull('created_by_trainer_id')->pluck('exercise_id', 'name');
        $plan = $followsPlan
            ? TrainingPlan::with('exercises.exercise')->where('athlete_id', $athlete->athlete_id)->where('status', 'active')->latest('training_plan_id')->first()
            : null;

        $routines = [];
        foreach ($program as $title => $rows) {
            $routine = Routine::create(['athlete_id' => $athlete->athlete_id, 'title' => $title]);
            foreach ($rows as $i => $row) {
                $routine->exercises()->create([
                    'exercise_id' => $ids[$row[0]], 'sort_order' => $i, 'rest_seconds' => $row[1],
                    'sets' => $this->sets($row, 1.0, 0, false),
                ]);
            }
            $routines[$title] = $routine->routine_id;
        }

        $days = [];
        for ($d = $weeks * 7; $d >= 1; $d--) {
            $day = $today->subDays($d);
            if (in_array($day->dayOfWeekIso, $weekdays, true)) {
                $days[] = $day;
            }
        }

        // One missed day early on: the weekly streak runs since then.
        unset($days[6]);
        $days = array_values($days);

        $titles = array_keys($program);
        $count = 0;
        foreach ($days as $n => $day) {
            $title = $titles[$n % count($titles)];
            // Each exercise moves up every third time, not all on the same day.
            $turn = intdiv($n, count($titles));
            $turns = max(1, intdiv(count($days) - 1, count($titles)));
            $progress = fn (int $i) => min(1, max(0, intdiv($turn + $i % 3, 3) * 3 - $i % 3) / $turns);
            // Every planned rep done: the weight goes up the next time (see the weight hints).
            $full = fn (int $i) => ($turn + $i % 3) % 3 === 2;
            $start = $day->setTime($hour, 5 + ($n * 7) % 40);
            $this->logger->record($athlete, [
                'title' => $title,
                'routine_id' => $routines[$title],
                'started_at' => $start->toIso8601String(),
                'finished_at' => $start->addMinutes(48 + ($n * 5) % 21)->toIso8601String(),
                'exercises' => array_map(fn ($row, $i) => [
                    'exercise_id' => $ids[$row[0]],
                    'rest_seconds' => $row[1],
                    'sets' => $this->sets($row, $progress($i), $n, ! $full($i)),
                ], $program[$title], array_keys($program[$title])),
            ]);
            $count++;
        }

        // The trainer sees which planned exercises were done since the plan started.
        if ($plan) {
            for ($d = min(13, (int) $plan->start_date->diffInDays($today)); $d >= 1; $d--) {
                $day = $today->subDays($d);
                foreach ($plan->exercises->where('day_of_week', $day->dayOfWeekIso)->values() as $i => $item) {
                    if ($d === 6 || ($d + $i) % 6 === 5) { // one whole day missed, and an exercise here and there
                        continue;
                    }
                    $item->logs()->create([
                        'athlete_id' => $athlete->athlete_id, 'completed_date' => $day->toDateString(),
                        'is_completed' => true, 'actual_weight' => $item->target_weight,
                    ]);
                }
            }
        }

        $latest = $plan ? $athlete->workoutSessions()->latest('session_date')->first() : null;
        if ($latest && $plan->trainer) {
            $latest->comments()->create(['user_id' => $plan->trainer->user_id, 'content' => 'Good work, the weights are moving up. Keep your back straight on the last reps and do not rush them.']);
            $latest->comments()->create(['user_id' => $athlete->user_id, 'content' => 'Thanks coach! The last set was hard, I will go slower next time.']);
        }

        return $count;
    }

    /** One warm-up for the heavy lifts, then working sets; the last set loses a rep or two. */
    private function sets(array $row, float $progress, int $n, bool $tired): array
    {
        [$name, , $count, $target, $from, $to] = $row;
        $sets = [];
        if ($from === null) {
            for ($i = 0; $i < $count; $i++) {
                $value = (int) round($target * (0.65 + 0.35 * $progress)) - ($tired ? $i : 0);
                $sets[] = $name === 'Plank' ? ['set_type' => 'normal', 'duration_seconds' => $value] : ['set_type' => 'normal', 'reps' => max(1, $value)];
            }

            return $sets;
        }

        $step = $to <= 16 ? 1 : 2.5;
        $weight = round(($from + ($to - $from) * $progress) / $step) * $step;
        if ($to >= 45) {
            $sets[] = ['set_type' => 'warmup', 'weight_kg' => round($weight * 0.5 / 2.5) * 2.5, 'reps' => 10];
        }
        for ($i = 0; $i < $count; $i++) {
            $sets[] = ['set_type' => 'normal', 'weight_kg' => $weight, 'reps' => $target - ($tired && $i === $count - 1 ? 1 + $n % 2 : 0)];
        }

        return $sets;
    }

    /** The last two weeks, plus today's breakfast. */
    private function meals(Athlete $athlete): void
    {
        $now = CarbonImmutable::now(config('meal_tracking.timezone'));
        $foods = Food::all()->keyBy('name');
        for ($d = 14; $d >= 0; $d--) {
            $day = $now->startOfDay()->subDays($d);
            foreach (self::MEALS[$d % 3] as [$type, $time, $name, $grams]) {
                $food = $foods[$name] ?? null;
                $at = $day->setTimeFromTimeString($time);
                if (! $food || $at->isAfter($now) || ($d === 0 && $type !== 'breakfast')) {
                    continue;
                }
                $grams = round($grams * (0.95 + ($d % 4) * 0.04));
                $per = fn ($value) => round((float) $value * $grams / 100, 2);
                $athlete->mealLogs()->create([
                    'food_id' => $food->food_id, 'name' => $food->name, 'meal_type' => $type, 'grams' => $grams,
                    'calories' => $per($food->calories_per_100g), 'protein_g' => $per($food->protein_per_100g),
                    'carbs_g' => $per($food->carbs_per_100g), 'fat_g' => $per($food->fat_per_100g),
                    'consumed_at' => $at->utc(),
                ]);
            }
        }
    }

    private function water(Athlete $athlete): void
    {
        $today = CarbonImmutable::now(config('fitsync.timezone'));
        foreach ([500, 2250, 2500, 1750, 2500, 3000, 2000, 2250, 2750, 1500, 2500, 2250, 2000, 2500] as $d => $ml) {
            $athlete->waterLogs()->create(['date' => $today->subDays($d)->toDateString(), 'ml' => $ml]);
        }
    }

    /** One weigh-in a week for nine weeks; small ups and downs, like a real scale. */
    private function weights(Athlete $athlete, float $start, float $perWeek, float $goal): void
    {
        $today = CarbonImmutable::now(config('fitsync.timezone'))->startOfDay();
        $wobble = [0, 0.1, -0.1, 0.2, 0, -0.1, 0.1, -0.1, 0];
        foreach ($wobble as $i => $extra) {
            ProgressWeight::create([
                'athlete_id' => $athlete->athlete_id, 'date' => $today->subWeeks(8 - $i)->toDateString(),
                'weight' => round($start + $perWeek * $i + $extra, 1),
            ]);
        }
        $athlete->progressGoal()->updateOrCreate(['athlete_id' => $athlete->athlete_id], ['goal_weight' => $goal]);
    }
}
