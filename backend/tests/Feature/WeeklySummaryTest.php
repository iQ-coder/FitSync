<?php

namespace Tests\Feature;

use App\Models\Exercise;
use App\Models\Food;
use App\Models\ProgressWeight;
use Carbon\CarbonImmutable;
use Database\Seeders\ExerciseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class WeeklySummaryTest extends TestCase
{
    use RefreshDatabase;

    public function test_compares_this_week_with_the_week_before(): void
    {
        $this->seed(ExerciseSeeder::class);
        $user = $this->makeAthleteUser();
        Sanctum::actingAs($user);
        $tz = config('fitsync.timezone');
        // A Friday, so both weeks have past days.
        $this->travelTo(CarbonImmutable::parse('2026-12-18 20:00', $tz));
        $bench = Exercise::where('name', 'Barbell Bench Press')->value('exercise_id');
        $food = Food::create(['name' => 'Rice', 'calories_per_100g' => 100, 'protein_per_100g' => 10, 'carbs_per_100g' => 0, 'fat_per_100g' => 0]);

        $workout = fn (string $at, float $kg) => $this->postJson('/api/workouts', [
            'started_at' => CarbonImmutable::parse($at, $tz)->toIso8601String(),
            'finished_at' => CarbonImmutable::parse($at, $tz)->addHour()->toIso8601String(),
            'exercises' => [['exercise_id' => $bench, 'sets' => [['weight_kg' => $kg, 'reps' => 10]]]],
        ])->assertCreated();
        $workout('2026-12-09 18:00', 40);
        $workout('2026-12-14 00:30', 50); // Monday just after midnight in Damascus, still Sunday in UTC
        $workout('2026-12-14 18:00', 45);

        $meal = fn (string $at, int $grams) => $this->postJson('/api/meal-logs', ['food_id' => $food->food_id, 'grams' => $grams, 'meal_type' => 'lunch',
            'consumed_at' => CarbonImmutable::parse($at, $tz)->format('Y-m-d\TH:i:sP')])->assertCreated();
        $meal('2026-12-13 23:30', 900); // last week
        $meal('2026-12-14 00:10', 1000);
        $meal('2026-12-16 13:00', 1000);
        $meal('2026-12-16 20:00', 1000);
        $meal('2026-12-18 08:00', 100); // today is not finished: left out of the average

        foreach (['2026-12-08' => 80, '2026-12-15' => 79.4] as $date => $weight) {
            ProgressWeight::create(['athlete_id' => $user->athlete->athlete_id, 'date' => $date, 'weight' => $weight]);
        }

        $this->getJson('/api/weekly-summary')->assertOk()
            ->assertJsonPath('data.week_start', '2026-12-14')->assertJsonPath('data.is_current', true)->assertJsonPath('data.goal_days', 3)
            ->assertJsonPath('data.this_week.workouts', 2)->assertJsonPath('data.this_week.training_days', 1)
            ->assertJsonPath('data.this_week.volume_kg', 950)->assertJsonPath('data.last_week.volume_kg', 400)
            ->assertJsonPath('data.this_week.food_days', 2)->assertJsonPath('data.this_week.avg_calories', 1500)->assertJsonPath('data.this_week.avg_protein_g', 150)
            ->assertJsonPath('data.last_week.avg_calories', 900)
            ->assertJsonPath('data.this_week.weight_change', -0.6)->assertJsonPath('data.last_week.weight_change', null)
            ->assertJsonCount(1, 'data.records')->assertJsonPath('data.records.0.set.weight_kg', 50);

        $this->getJson('/api/weekly-summary?date=2026-12-13')->assertOk()
            ->assertJsonPath('data.week_start', '2026-12-07')->assertJsonPath('data.is_current', false)->assertJsonPath('data.this_week.workouts', 1)
            ->assertJsonPath('data.records', [])->assertJsonPath('data.last_week.avg_calories', null);
        $this->getJson('/api/weekly-summary?date=2026-12-19')->assertStatus(422);
        Sanctum::actingAs($this->makeTrainer());
        $this->getJson('/api/weekly-summary')->assertForbidden();
    }
}
