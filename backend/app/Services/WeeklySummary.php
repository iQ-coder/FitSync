<?php

namespace App\Services;

use App\Models\Athlete;
use App\Models\MealLog;
use App\Models\WorkoutSet;
use Carbon\CarbonImmutable;

/** One week (Monday to Sunday) of training, food and weight next to the week before. */
class WeeklySummary
{
    public function for(Athlete $athlete, CarbonImmutable $day): array
    {
        $week = $day->startOfWeek(CarbonImmutable::MONDAY)->startOfDay();
        $today = CarbonImmutable::now(config('fitsync.timezone'));
        $end = $week->addDays(6);
        $plan = $athlete->nutritionPlans()->where('is_active', true)
            ->whereDate('start_date', '<=', $end->toDateString())->whereDate('end_date', '>=', $week->toDateString())
            ->latest('start_date')->first();

        return [
            'week_start' => $week->toDateString(),
            'week_end' => $end->toDateString(),
            'is_current' => $end->toDateString() >= $today->toDateString(),
            'this_week' => $this->week($athlete, $week),
            'last_week' => $this->week($athlete, $week->subWeek()),
            'goal_days' => WeeklyStreak::goalOn($athlete, $week),
            'target_calories' => $plan ? (float) $plan->daily_calories_target : null,
            'records' => $this->records($athlete, $week),
        ];
    }

    private function week(Athlete $athlete, CarbonImmutable $start): array
    {
        $from = $start->toDateString();
        $to = $start->addDays(6)->toDateString();

        $sessions = $athlete->workoutSessions()->where('status', 'completed')
            ->whereDate('session_date', '>=', $from)->whereDate('session_date', '<=', $to)->get();

        // Averages count only the days with something logged: an empty day is not a day without food.
        $meals = $athlete->mealLogs()
            ->where('consumed_at', '>=', $start->utc())->where('consumed_at', '<', $start->addWeek()->utc())
            ->get(['consumed_at', 'calories', 'protein_g']);
        $byDay = $meals->groupBy(fn (MealLog $m) => CarbonImmutable::parse($m->consumed_at)->setTimezone($start->getTimezone())->toDateString());
        if ($byDay->count() > 1) { // today is not finished yet
            $byDay->forget(CarbonImmutable::now($start->getTimezone())->toDateString());
        }
        $days = $byDay->count();
        $meals = $byDay->flatten(1);

        $inWeek = $athlete->progressWeights()->whereDate('date', '>=', $from)->whereDate('date', '<=', $to)->orderByDesc('date')->value('weight');
        $before = $inWeek === null ? null : $athlete->progressWeights()->whereDate('date', '<', $from)->orderByDesc('date')->value('weight');

        $water = $athlete->waterLogs()->where('ml', '>', 0)->where('date', '>=', $from)->where('date', '<=', $to)->pluck('ml', 'date');
        if ($water->count() > 1) {
            $water->forget(CarbonImmutable::now($start->getTimezone())->toDateString());
        }

        return [
            'workouts' => $sessions->count(),
            'training_days' => $sessions->map(fn ($s) => $s->session_date->toDateString())->unique()->count(),
            'volume_kg' => round((float) $sessions->sum('volume_kg'), 2),
            'duration_seconds' => (int) $sessions->sum(fn ($s) => $s->duration_seconds ?? $s->duration_minutes * 60),
            'sets' => (int) $sessions->sum('sets_count'),
            'food_days' => $days,
            'avg_calories' => $days ? round($meals->sum('calories') / $days) : null,
            'avg_protein_g' => $days ? round($meals->sum('protein_g') / $days) : null,
            'avg_water_ml' => $water->isEmpty() ? null : (int) round($water->avg()),
            'weight' => $inWeek === null ? null : (float) $inWeek,
            'weight_change' => $before === null ? null : round((float) $inWeek - (float) $before, 1),
        ];
    }

    /** The exercises with a new personal record this week, with the best of those sets. */
    private function records(Athlete $athlete, CarbonImmutable $start): array
    {
        return WorkoutSet::where('is_record', true)
            ->whereHas('workoutExercise.session', fn ($q) => $q
                ->where('athlete_id', $athlete->athlete_id)
                ->whereDate('session_date', '>=', $start->toDateString())
                ->whereDate('session_date', '<=', $start->addDays(6)->toDateString()))
            ->with('workoutExercise')
            ->get()
            ->groupBy(fn (WorkoutSet $s) => $s->workoutExercise->exercise_name)
            ->map(function ($sets, $name) {
                $best = $sets->sortByDesc(fn (WorkoutSet $s) => [$s->weight_kg, $s->reps, $s->duration_seconds, $s->distance_km])->first();

                return [
                    'exercise_id' => $best->workoutExercise->exercise_id,
                    'name' => $name,
                    'tracking' => $best->workoutExercise->tracking,
                    'set' => $best->toApiArray(),
                ];
            })
            ->sortBy('name')->values()->all();
    }
}
