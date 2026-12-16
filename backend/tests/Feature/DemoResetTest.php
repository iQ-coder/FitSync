<?php

namespace Tests\Feature;

use App\Models\Exercise;
use App\Models\Routine;
use App\Models\User;
use App\Models\WorkoutSession;
use App\Services\WorkoutLogger;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DemoResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_reset_rebuilds_only_the_demo_athletes(): void
    {
        $this->seed(DatabaseSeeder::class);
        $omar = User::where('email', 'athlete@example.test')->first()->athlete;
        $real = $this->makeAthleteUser()->athlete;
        $workout = fn () => [
            'title' => 'Mine', 'started_at' => now()->subHour()->toIso8601String(),
            'exercises' => [['exercise_id' => Exercise::where('name', 'Push-up')->value('exercise_id'), 'sets' => [['reps' => 5]]]],
        ];
        app(WorkoutLogger::class)->record($real, $workout());
        app(WorkoutLogger::class)->record($omar, $workout());
        Routine::create(['athlete_id' => $omar->athlete_id, 'title' => 'Leftover']);
        $plan = $omar->trainingPlans()->first();
        $plan->exercises()->first()->update(['sets' => 9]);
        $plan->update(['start_date' => '2020-01-01', 'end_date' => '2020-02-01']);
        $seeded = $omar->workoutSessions()->count() - 1;

        $this->artisan('demo:reset', ['--force' => true])->assertSuccessful();

        $this->assertSame($seeded, $omar->workoutSessions()->count());
        $this->assertSame(['Leg day', 'Pull day', 'Push day'], Routine::where('athlete_id', $omar->athlete_id)->orderBy('title')->pluck('title')->all());
        $this->assertSame(1, WorkoutSession::where('athlete_id', $real->athlete_id)->count());

        $this->assertSame(16, $plan->exercises()->count());
        $this->assertSame(3, $plan->exercises()->first()->sets);
        $this->assertTrue($plan->fresh()->end_date->isFuture());
        $this->assertLessThanOrEqual(8, $omar->workoutSessions()->max('records_count'));
        $this->assertGreaterThan(0, $omar->workoutSessions()->sum('records_count'));

        \Laravel\Sanctum\Sanctum::actingAs($omar->user);
        $this->getJson('/api/meal-logs/summary?date='.CarbonImmutable::now(config('meal_tracking.timezone'))->subDay()->toDateString())
            ->assertOk()
            ->assertJsonPath('target_calories', 2600)
            ->assertJsonPath('target_macros.protein_g', 160)
            ->assertJson(fn ($json) => $json->where('logged_calories', fn ($kcal) => $kcal > 2000 && $kcal < 3000)->etc());

        $stats = app(WorkoutLogger::class)->stats($omar);
        $this->assertSame([], collect($stats['muscles']['today'])->all());
        $this->assertNotEmpty($stats['muscles']['month']);
        $this->assertSame(3, $stats['weekly']['goal']);
        $this->assertGreaterThanOrEqual(6, $stats['weekly']['streak_weeks']);
        $today = CarbonImmutable::now(config('fitsync.timezone'))->toDateString();
        $this->assertSame(0, $omar->workoutSessions()->whereDate('session_date', '>=', $today)->count());
    }
}
