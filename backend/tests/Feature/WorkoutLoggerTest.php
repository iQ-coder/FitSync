<?php

namespace Tests\Feature;

use App\Models\Exercise;
use App\Models\TrainingLog;
use App\Models\TrainingPlan;
use App\Models\TrainingPlanExercise;
use App\Models\User;
use App\Support\Muscles;
use App\Models\WorkoutSet;
use Database\Seeders\ExerciseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class WorkoutLoggerTest extends TestCase
{
    use RefreshDatabase;

    private User $athlete;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ExerciseSeeder::class);
        $this->athlete = $this->makeAthleteUser();
        Sanctum::actingAs($this->athlete);
    }

    private function ex(string $name): int
    {
        return Exercise::where('name', $name)->value('exercise_id');
    }

    private function workout(array $exercises, array $extra = []): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('/api/workouts', $extra + [
            'title' => 'Push day',
            'started_at' => now()->subMinutes(65)->toIso8601String(),
            'finished_at' => now()->subMinutes(2)->toIso8601String(),
            'exercises' => $exercises,
        ]);
    }

    private function bench(array $sets): array
    {
        return ['exercise_id' => $this->ex('Barbell Bench Press'), 'rest_seconds' => 120, 'sets' => $sets];
    }

    public function test_saves_completed_sets_and_totals(): void
    {
        $res = $this->workout([
            $this->bench([
                ['set_type' => 'warmup', 'weight_kg' => 40, 'reps' => 10, 'is_completed' => true],
                ['weight_kg' => 60, 'reps' => 8, 'is_completed' => true],
                ['weight_kg' => 60, 'reps' => 7, 'is_completed' => true],
                ['weight_kg' => 60, 'reps' => 6, 'is_completed' => false], // not done: dropped
            ]),
            // Plank records time only: weight/reps sent by mistake are ignored.
            ['exercise_id' => $this->ex('Plank'), 'sets' => [['duration_seconds' => 60, 'weight_kg' => 99, 'reps' => 5]]],
            ['exercise_id' => $this->ex('Treadmill Run'), 'sets' => [['distance_km' => 3.2, 'duration_seconds' => 1200]]],
            // No completed set: the exercise is not saved.
            ['exercise_id' => $this->ex('Push-up'), 'sets' => [['reps' => 20, 'is_completed' => false]]],
        ])->assertCreated();

        $data = $res->json('data');
        $this->assertSame('Push day', $data['title']);
        $this->assertSame(5, $data['sets_count']);
        $this->assertEquals(40 * 10 + 60 * 8 + 60 * 7, $data['volume_kg']);
        $this->assertEqualsWithDelta(63 * 60, $data['duration_seconds'], 5);
        $this->assertSame(['Barbell Bench Press', 'Plank', 'Treadmill Run'], array_column($data['exercises'], 'name'));

        $plank = $data['exercises'][1]['sets'][0];
        $this->assertSame(60, $plank['duration_seconds']);
        $this->assertNull($plank['weight_kg']);
        $this->assertNull($plank['reps']);
        $this->assertEquals(3.2, $data['exercises'][2]['sets'][0]['distance_km']);

        // First time an exercise is logged: no records yet.
        $this->assertSame([], $res->json('records'));

        // Shows up in the history list with the old-style minutes filled in.
        $list = $this->getJson('/api/workouts')->assertOk()->json('data');
        $this->assertCount(1, $list);
        $this->assertSame(3, $list[0]['exercises'][0]['sets_count']); // warm-up + 2 done sets
    }

    public function test_personal_records(): void
    {
        $this->workout([$this->bench([['weight_kg' => 60, 'reps' => 8], ['weight_kg' => 65, 'reps' => 5]])])->assertCreated();

        // Heavier warm-up does not count; 70x7 (490 kg) beats weight, 1RM and set volume (60x8 = 480).
        $res = $this->workout([$this->bench([
            ['set_type' => 'warmup', 'weight_kg' => 100, 'reps' => 1],
            ['weight_kg' => 70, 'reps' => 7],
        ])])->assertCreated();

        $records = collect($res->json('records'))->keyBy('metric');
        $this->assertEqualsCanonicalizing(['weight', 'one_rm', 'volume'], $records->keys()->all());
        $this->assertEquals(70, $records['weight']['value']);
        $this->assertEquals(65, $records['weight']['previous']);
        $this->assertEquals(round(70 * (1 + 7 / 30), 2), $records['one_rm']['value']);
        $this->assertSame(3, $res->json('data.records_count'));

        $sets = $res->json('data.exercises.0.sets');
        $this->assertFalse($sets[0]['is_record']);
        $this->assertTrue($sets[1]['is_record']);

        // A lighter workout sets no records.
        $this->workout([$this->bench([['weight_kg' => 50, 'reps' => 5]])])->assertJsonPath('records', []);
    }

    public function test_previous_sets_and_exercise_history(): void
    {
        $bench = $this->ex('Barbell Bench Press');
        $this->workout([$this->bench([['weight_kg' => 60, 'reps' => 8]])], ['started_at' => now()->subDays(3)->toIso8601String(), 'finished_at' => now()->subDays(3)->addHour()->toIso8601String()]);
        $this->workout([$this->bench([['weight_kg' => 62.5, 'reps' => 8], ['weight_kg' => 62.5, 'reps' => 6]])]);

        $prev = $this->getJson('/api/workouts/previous?exercise_ids='.$bench.','.$this->ex('Plank'))->assertOk()->json('data');
        $this->assertEquals([62.5, 62.5], array_column($prev[$bench], 'weight_kg'));
        $this->assertSame([], $prev[$this->ex('Plank')]);
        $dates = $this->getJson('/api/workouts/previous?exercise_ids='.$bench.','.$this->ex('Plank'))->json('dates');
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', $dates[$bench]);
        $this->assertNull($dates[$this->ex('Plank')]);

        $history = $this->getJson("/api/exercises/{$bench}/history")->assertOk()->json('data');
        $this->assertSame('weight_reps', $history['exercise']['tracking']);
        $this->assertEquals(62.5, $history['records']['weight']);
        $this->assertSame(3, $history['records']['total_sets']);
        $this->assertEquals(62.5, $history['records']['best_set']['weight_kg']);
        $this->assertSame(8, $history['records']['best_set']['reps']);
        $this->assertCount(2, $history['chart']);
        $this->assertTrue($history['chart'][0]['date'] < $history['chart'][1]['date']);
        $this->assertCount(2, $history['sessions']);

        $this->getJson('/api/workouts/previous?exercise_ids=1;drop')->assertStatus(422);
    }

    public function test_stats(): void
    {
        $this->workout([$this->bench([['weight_kg' => 60, 'reps' => 10]])]);
        $this->workout([['exercise_id' => $this->ex('Barbell Back Squat'), 'sets' => [['weight_kg' => 80, 'reps' => 5], ['weight_kg' => 80, 'reps' => 5]]]]);

        $stats = $this->getJson('/api/workouts/stats')->assertOk()->json('data');
        $this->assertCount(12, $stats['weeks']);
        $this->assertSame(2, end($stats['weeks'])['workouts']);
        $this->assertEquals(600 + 800, end($stats['weeks'])['volume_kg']);
        $this->assertSame(3, $stats['weekly']['goal']);
        $this->assertSame(1, $stats['weekly']['done']); // two workouts, one day
        $this->assertSame(2, $stats['total_workouts']);
        $this->assertSame([['muscle_group' => 'legs', 'sets' => 2], ['muscle_group' => 'chest', 'sets' => 1]], $stats['muscle_split_30d']);
        $this->assertContains('quads', array_column($stats['muscles']['month'], 'muscle'));
    }

    public function test_muscles_count_main_sets_full_and_helpers_half(): void
    {
        $id = $this->workout([$this->bench([
            ['set_type' => 'warmup', 'weight_kg' => 40, 'reps' => 10, 'is_completed' => true], // not counted
            ['weight_kg' => 60, 'reps' => 8, 'is_completed' => true],
            ['weight_kg' => 60, 'reps' => 7, 'is_completed' => true],
            ['weight_kg' => 60, 'reps' => 6, 'is_completed' => true],
        ])])->json('data.session_id');

        $expected = ['chest' => 3, 'shoulders' => 1.5, 'triceps' => 1.5];
        $this->assertEquals($expected, array_column($this->getJson("/api/workouts/{$id}")->json('data.muscles'), 'sets', 'muscle'));
        $this->assertEquals($expected, array_column($this->getJson('/api/workouts/stats')->json('data.muscles.month'), 'sets', 'muscle'));
    }

    public function test_muscles_by_period(): void
    {
        $squat = fn ($at) => $this->workout(
            [['exercise_id' => $this->ex('Leg Extension'), 'sets' => [['weight_kg' => 40, 'reps' => 10, 'is_completed' => true]]]],
            ['title' => 'Legs', 'started_at' => $at->toIso8601String(), 'finished_at' => $at->addMinutes(30)->toIso8601String()]
        )->assertCreated();
        $squat(now()->subDays(20)->toImmutable());
        $squat(now()->subDays(3)->toImmutable());

        $sets = fn () => collect($this->getJson('/api/workouts/stats')->assertOk()->json('data.muscles'))
            ->map(fn ($m) => array_column($m, 'sets', 'muscle'))->all();
        $this->assertEquals(['today' => [], 'last' => ['quads' => 1], 'week' => ['quads' => 1], 'month' => ['quads' => 2]], $sets());

        // A workout today becomes both "today" and "last".
        $now = now()->toImmutable();
        $this->workout(
            [['exercise_id' => $this->ex('Crunch'), 'sets' => [['reps' => 20, 'is_completed' => true]]]],
            ['title' => 'Abs', 'started_at' => $now->subMinute()->toIso8601String(), 'finished_at' => $now->toIso8601String()]
        )->assertCreated();
        $this->assertEquals(['abs' => 1], $sets()['today']);
        $this->assertEquals(['abs' => 1], $sets()['last']);
        $this->assertSame('Abs', $this->getJson('/api/workouts/stats')->json('data.last_workout.title'));
    }

    public function test_previous_returns_muscles_for_live_map(): void
    {
        $id = $this->ex('Barbell Bench Press');
        $this->assertSame([['chest'], ['shoulders', 'triceps']], $this->getJson("/api/workouts/previous?exercise_ids={$id}")->json("muscles.{$id}"));
    }

    public function test_every_library_exercise_has_a_muscle_map(): void
    {
        foreach (Exercise::all() as $e) {
            // Unknown group: only the by-name map can answer.
            $this->assertNotEmpty(Muscles::of($e->name, null)[0], $e->name);
        }
    }

    public function test_workout_from_trainer_plan_updates_plan_log(): void
    {
        $plan = TrainingPlan::create([
            'athlete_id' => $this->athlete->athlete->athlete_id, 'title' => 'Strength', 'duration_weeks' => 4,
            'difficulty' => 'beginner', 'status' => 'active', 'start_date' => now()->subWeek()->toDateString(), 'end_date' => now()->addWeeks(3)->toDateString(),
        ]);
        $planEx = TrainingPlanExercise::create([
            'training_plan_id' => $plan->training_plan_id, 'exercise_id' => $this->ex('Barbell Bench Press'),
            'day_of_week' => now(config('fitsync.timezone'))->dayOfWeekIso, 'sets' => 3, 'reps' => 8,
        ]);

        $this->workout([$this->bench([['weight_kg' => 55, 'reps' => 8], ['weight_kg' => 57.5, 'reps' => 8]]) + ['plan_exercise_id' => $planEx->plan_exercise_id]], [
            'training_plan_id' => $plan->training_plan_id,
        ])->assertCreated();

        $log = TrainingLog::where('plan_exercise_id', $planEx->plan_exercise_id)->first();
        $this->assertTrue((bool) $log->is_completed);
        $this->assertEquals(57.5, $log->actual_weight);
    }

    public function test_routines_crud_and_ownership(): void
    {
        $routine = $this->postJson('/api/routines', [
            'title' => 'Upper A',
            'exercises' => [
                $this->bench([['set_type' => 'warmup', 'weight_kg' => 40, 'reps' => 10], ['weight_kg' => 60, 'reps' => 8]]),
                ['exercise_id' => $this->ex('Pull-up'), 'superset_group' => 1, 'sets' => [['reps' => 8], ['reps' => 8]]],
            ],
        ])->assertCreated()->json('data');

        $this->assertSame('Barbell Bench Press', $routine['exercises'][0]['name']);
        $this->assertSame('warmup', $routine['exercises'][0]['sets'][0]['set_type']);
        $this->assertSame('reps', $routine['exercises'][1]['tracking']);

        $this->putJson("/api/routines/{$routine['routine_id']}", [
            'title' => 'Upper A (v2)',
            'exercises' => [$this->bench([['weight_kg' => 62.5, 'reps' => 8]])],
        ])->assertOk()->assertJsonPath('data.title', 'Upper A (v2)')->assertJsonCount(1, 'data.exercises');

        $this->getJson('/api/routines')->assertOk()->assertJsonCount(1, 'data');

        // Another athlete cannot see or change it.
        Sanctum::actingAs($this->makeAthleteUser());
        $this->getJson("/api/routines/{$routine['routine_id']}")->assertNotFound();
        $this->deleteJson("/api/routines/{$routine['routine_id']}")->assertNotFound();
        $this->getJson('/api/routines')->assertJsonCount(0, 'data');

        Sanctum::actingAs($this->athlete);
        $this->deleteJson("/api/routines/{$routine['routine_id']}")->assertOk();
        $this->getJson('/api/routines')->assertJsonCount(0, 'data');
    }

    public function test_edit_delete_and_ownership_of_workouts(): void
    {
        $id = $this->workout([$this->bench([['weight_kg' => 60, 'reps' => 8]])])->json('data.session_id');

        $this->patchJson("/api/workouts/{$id}", ['title' => 'Chest', 'notes' => 'Felt strong'])
            ->assertOk()->assertJsonPath('data.title', 'Chest');

        Sanctum::actingAs($this->makeAthleteUser());
        $this->getJson("/api/workouts/{$id}")->assertNotFound();
        $this->deleteJson("/api/workouts/{$id}")->assertNotFound();

        Sanctum::actingAs($this->athlete);
        $this->deleteJson("/api/workouts/{$id}")->assertOk();
        $this->assertSame(0, WorkoutSet::count());
    }

    public function test_validation(): void
    {
        // Nothing completed.
        $this->workout([$this->bench([['weight_kg' => 60, 'reps' => 8, 'is_completed' => false]])])
            ->assertStatus(422)->assertJsonValidationErrors('exercises');

        // Finished before it started; bad set type.
        $this->workout([$this->bench([['set_type' => 'mega', 'weight_kg' => 60, 'reps' => 8]])], [
            'finished_at' => now()->subHours(3)->toIso8601String(),
        ])->assertJsonValidationErrors(['finished_at', 'exercises.0.sets.0.set_type']);

        // A custom exercise from a trainer who is not this athlete's trainer.
        $other = $this->makeTrainer();
        $custom = Exercise::create(['name' => 'Secret Move', 'muscle_group' => 'core', 'difficulty' => 'beginner', 'created_by_trainer_id' => $other->trainer->trainer_id]);
        $this->workout([['exercise_id' => $custom->exercise_id, 'sets' => [['reps' => 5]]]])
            ->assertJsonValidationErrors('exercises.0.exercise_id');

        // Trainers cannot use the athlete logger.
        Sanctum::actingAs($other);
        $this->getJson('/api/workouts')->assertForbidden();
    }
}
