<?php

namespace App\Services;

use App\Models\TrainingLog;
use App\Models\TrainingPlan;
use Carbon\CarbonImmutable;

/** Adherence figures shown to athletes and trainers. */
class TrainingStats
{
    /**
     * Percentage of the exercises scheduled in the last $days days (inside
     * the plan's dates, up to today) that the athlete marked as done.
     */
    public static function adherence(TrainingPlan $plan, int $days): ?int
    {
        [$scheduled, $done] = self::counts($plan, $days);

        return $scheduled === 0 ? null : (int) round($done / $scheduled * 100);
    }

    /** Per-day scheduled vs completed counts, for charts. */
    public static function dailyCompletion(TrainingPlan $plan, int $days): array
    {
        $plan->loadMissing('exercises');
        $tz = config('fitsync.timezone');
        $today = CarbonImmutable::now($tz)->startOfDay();
        $perDay = $plan->exercises->groupBy('day_of_week')->map->count();

        $logs = TrainingLog::whereIn('plan_exercise_id', $plan->exercises->pluck('plan_exercise_id'))
            ->where('is_completed', true)
            ->whereDate('completed_date', '>=', $today->subDays($days - 1)->toDateString())
            ->get()
            ->groupBy(fn (TrainingLog $l) => $l->completed_date->format('Y-m-d'))
            ->map->count();

        $out = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $d = $today->subDays($i);
            $inPlan = self::inPlan($plan, $d->toDateString());
            $out[] = [
                'date' => $d->toDateString(),
                'scheduled' => $inPlan ? (int) ($perDay[$d->dayOfWeekIso] ?? 0) : 0,
                'completed' => (int) ($logs[$d->toDateString()] ?? 0),
            ];
        }

        return $out;
    }

    /** Compares calendar dates as strings, so timezones cannot shift a day. */
    public static function inPlan(TrainingPlan $plan, string $date): bool
    {
        return $date >= $plan->start_date->format('Y-m-d')
            && $date <= $plan->end_date->format('Y-m-d');
    }

    private static function counts(TrainingPlan $plan, int $days): array
    {
        $rows = self::dailyCompletion($plan, $days);

        return [
            array_sum(array_column($rows, 'scheduled')),
            array_sum(array_map(fn ($r) => min($r['completed'], $r['scheduled']), $rows)),
        ];
    }
}
