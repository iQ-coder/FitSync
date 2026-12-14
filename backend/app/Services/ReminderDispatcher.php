<?php

namespace App\Services;

use App\Models\Reminder;
use Carbon\CarbonImmutable;

/**
 * Turns due reminders into notifications. Runs every minute from the
 * scheduler (`php artisan schedule:work`), so a reminder is delivered no
 * later than one minute after its time (acceptance criterion).
 */
class ReminderDispatcher
{
    /** Reminders older than this are skipped (e.g. the scheduler was down). */
    private const GRACE_MINUTES = 10;

    public function dispatch(?CarbonImmutable $now = null): int
    {
        $tz = config('fitsync.timezone');
        $now = ($now ?? CarbonImmutable::now())->timezone($tz);
        $today = $now->toDateString();
        $sent = 0;

        $reminders = Reminder::with(['user', 'nutritionPlan', 'trainingPlan'])
            ->where('is_active', true)
            ->get();

        foreach ($reminders as $reminder) {
            if (! $reminder->user?->is_active || ! $reminder->planIsRunning($today)) {
                continue;
            }

            if ($reminder->recurrence === 'once' && $reminder->remind_date?->format('Y-m-d') !== $today) {
                continue;
            }

            if ($reminder->recurrence === 'weekly' && (int) $reminder->day_of_week !== $now->dayOfWeekIso) {
                continue;
            }

            $time = substr((string) $reminder->remind_time, 0, 5);
            $due = CarbonImmutable::createFromFormat('Y-m-d H:i', "{$today} {$time}", $tz);

            if ($due->gt($now) || $due->lt($now->subMinutes(self::GRACE_MINUTES))) {
                continue;
            }

            if ($reminder->last_sent_at !== null && $reminder->last_sent_at->gte($due)) {
                continue;
            }

            Notifier::send(
                $reminder->user_id,
                $this->title($reminder),
                $reminder->title,
                'reminder',
                $this->link($reminder)
            );

            $reminder->last_sent_at = $now->utc();
            if ($reminder->recurrence === 'once') {
                $reminder->is_active = false;
            }
            $reminder->save();

            $sent++;
        }

        return $sent;
    }

    private function title(Reminder $r): string
    {
        return match ($r->reminder_type) {
            'workout' => 'Workout time',
            'supplement' => 'Supplement dose',
            'meal' => 'Meal time',
            default => 'Reminder',
        };
    }

    private function link(Reminder $r): string
    {
        return match ($r->reminder_type) {
            'workout' => '/workouts',
            'supplement', 'meal' => '/nutrition',
            default => '/reminders',
        };
    }
}
