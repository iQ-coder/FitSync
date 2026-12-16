<?php

namespace Tests\Feature;

use App\Models\Exercise;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\ExerciseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class WeeklyGoalTest extends TestCase
{
    use RefreshDatabase;

    private User $athlete;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ExerciseSeeder::class);
        $this->travelTo(CarbonImmutable::parse('2026-12-17 18:00', config('fitsync.timezone'))); // a Thursday
        $this->athlete = $this->makeAthleteUser();
        Sanctum::actingAs($this->athlete);
    }

    /** Logs a workout on each date and returns the last response's "goal reached" flag. */
    private function train(string ...$dates): bool
    {
        foreach ($dates as $date) {
            $start = CarbonImmutable::parse("$date 10:00", config('fitsync.timezone'));
            $reached = $this->postJson('/api/workouts', [
                'started_at' => $start->toIso8601String(), 'finished_at' => $start->addHour()->toIso8601String(),
                'exercises' => [['exercise_id' => Exercise::where('name', 'Push-up')->value('exercise_id'), 'sets' => [['reps' => 10]]]],
            ])->assertCreated()->json('weekly_goal_reached');
        }

        return $reached;
    }

    private function weekly(): array
    {
        return $this->getJson('/api/workouts/stats')->assertOk()->json('data.weekly');
    }

    public function test_new_athlete_starts_with_three_days_and_no_streak(): void
    {
        $this->assertSame(['goal' => 3, 'done' => 0, 'days' => [], 'streak_weeks' => 0, 'best_streak' => 0], $this->weekly());
    }

    public function test_streak_counts_weeks_that_reached_the_goal(): void
    {
        $this->train('2026-11-23', '2026-11-25', '2026-11-29'); // reached (Sunday belongs to this week)
        $this->train('2026-11-30', '2026-12-02', '2026-12-04'); // reached
        $this->train('2026-12-07', '2026-12-08', '2026-12-13'); // reached
        $this->train('2026-12-14');
        // The open week does not break the streak.
        $this->assertSame(['goal' => 3, 'done' => 1, 'days' => [1], 'streak_weeks' => 3, 'best_streak' => 3], $this->weekly());

        $this->assertFalse($this->train('2026-12-15'));
        $this->assertFalse($this->train('2026-12-15')); // second workout on the same day
        $this->assertTrue($this->train('2026-12-17'));
        $this->assertFalse($this->train('2026-12-17')); // only announced once
        $this->assertSame(['goal' => 3, 'done' => 3, 'days' => [1, 2, 4], 'streak_weeks' => 4, 'best_streak' => 4], $this->weekly());
        $this->getJson('/api/dashboard')->assertJsonPath('training.weekly.streak_weeks', 4);

        // Next week starts empty; a missed week ends the streak but the best one stays.
        $this->travelTo(now()->addWeek());
        $this->assertSame([0, 4], [$this->weekly()['done'], $this->weekly()['streak_weeks']]);
        $this->travelTo(now()->addWeek());
        $this->assertSame([0, 4], [$this->weekly()['streak_weeks'], $this->weekly()['best_streak']]);
    }

    public function test_changing_the_goal_keeps_earlier_weeks(): void
    {
        $this->train('2026-12-07', '2026-12-08', '2026-12-09', '2026-12-14');
        $this->putJson('/api/workouts/weekly-goal', ['days' => 5])->assertOk()
            ->assertJsonPath('data.goal', 5)->assertJsonPath('data.streak_weeks', 1);
        $this->putJson('/api/workouts/weekly-goal', ['days' => 1])->assertOk()
            ->assertJsonPath('data.goal', 1)->assertJsonPath('data.streak_weeks', 2);
        $this->assertSame(1, $this->athlete->athlete->weeklyGoals()->count());

        foreach ([0, 8, 'x', null] as $bad) {
            $this->putJson('/api/workouts/weekly-goal', ['days' => $bad])->assertJsonValidationErrors('days');
        }

        Sanctum::actingAs($this->makeAthleteUser());
        $this->assertSame(3, $this->weekly()['goal']);
        Sanctum::actingAs($this->makeTrainer());
        $this->putJson('/api/workouts/weekly-goal', ['days' => 2])->assertForbidden();
    }
}
