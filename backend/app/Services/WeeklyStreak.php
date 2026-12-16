<?php

namespace App\Services;

use App\Models\Athlete;
use App\Models\WorkoutSession;
use Carbon\CarbonImmutable;

/**
 * Weekly training goal and streak. The goal counts training days, so two
 * workouts on one day count once. Weeks start on Monday.
 */
class WeeklyStreak
{
    public const DEFAULT_DAYS = 3;

    private static function thisWeek(): CarbonImmutable
    {
        return CarbonImmutable::now(config('fitsync.timezone'))->startOfWeek(CarbonImmutable::MONDAY);
    }

    /**
     * @return array{goal: int, done: int, days: int[], streak_weeks: int, best_streak: int}
     */
    public static function summary(Athlete $athlete): array
    {
        $thisWeek = self::thisWeek();
        $current = $thisWeek->toDateString();

        // Monday of each week => weekdays trained (1 = Monday)
        $trained = [];
        $athlete->workoutSessions()->where('status', 'completed')->distinct()->toBase()->pluck('session_date')
            ->each(function ($date) use (&$trained) {
                $day = CarbonImmutable::parse(substr((string) $date, 0, 10));
                $trained[$day->startOfWeek(CarbonImmutable::MONDAY)->toDateString()][$day->dayOfWeekIso] = true;
            });

        $goals = $athlete->weeklyGoals()->orderBy('from_week')->toBase()->get(['from_week', 'days'])
            ->mapWithKeys(fn ($g) => [substr((string) $g->from_week, 0, 10) => (int) $g->days])->all();

        $goal = self::DEFAULT_DAYS;
        $streak = 0;
        $best = 0;
        $first = $trained ? min(array_keys($trained)) : $current;
        $start = min([$first, $current, ...array_keys($goals)]);

        for ($week = CarbonImmutable::parse($start); $week->toDateString() <= $current; $week = $week->addWeek()) {
            $key = $week->toDateString();
            $goal = $goals[$key] ?? $goal;
            if (count($trained[$key] ?? []) >= $goal) {
                $best = max($best, ++$streak);
            } elseif ($key !== $current) { // This week is still open: it cannot break the streak yet.
                $streak = 0;
            }
        }

        $days = array_keys($trained[$current] ?? []);
        sort($days);

        return ['goal' => $goal, 'done' => count($days), 'days' => $days, 'streak_weeks' => $streak, 'best_streak' => $best];
    }

    /** The goal that was valid in the week starting on this Monday. */
    public static function goalOn(Athlete $athlete, CarbonImmutable $monday): int
    {
        return (int) ($athlete->weeklyGoals()->whereDate('from_week', '<=', $monday->toDateString())->orderByDesc('from_week')->value('days') ?? self::DEFAULT_DAYS);
    }

    /** Applies from the current week on. */
    public static function setGoal(Athlete $athlete, int $days): void
    {
        $athlete->weeklyGoals()->updateOrCreate(['from_week' => self::thisWeek()->toDateString()], ['days' => $days]);
    }

    /** True when this workout is the one that completed this week's goal. */
    public static function justReached(Athlete $athlete, WorkoutSession $session): bool
    {
        $date = $session->session_date->toDateString();
        if ($date < self::thisWeek()->toDateString()) {
            return false;
        }

        $week = self::summary($athlete);

        return $week['done'] === $week['goal']
            && $athlete->workoutSessions()->where('status', 'completed')->whereDate('session_date', $date)->count() === 1;
    }
}
