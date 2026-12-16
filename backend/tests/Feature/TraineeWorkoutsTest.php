<?php

namespace Tests\Feature;

use App\Models\Exercise;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\BookingService;
use Database\Seeders\ExerciseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TraineeWorkoutsTest extends TestCase
{
    use RefreshDatabase;

    private User $trainer;

    private User $athlete;

    private int $bench;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ExerciseSeeder::class);
        $this->trainer = $this->makeTrainer();
        $this->athlete = $this->makeAthleteUser();
        $this->bench = Exercise::where('name', 'Barbell Bench Press')->value('exercise_id');
    }

    private function link(): void
    {
        BookingService::link($this->athlete->athlete->trainers(), $this->trainer->trainer->trainer_id);
    }

    private function log(float $kg, int $daysAgo): int
    {
        Sanctum::actingAs($this->athlete);

        return $this->postJson('/api/workouts', [
            'title' => 'Push day',
            'started_at' => now()->subDays($daysAgo)->subMinutes(60)->toIso8601String(),
            'finished_at' => now()->subDays($daysAgo)->toIso8601String(),
            'exercises' => [['exercise_id' => $this->bench, 'sets' => [['set_type' => 'warmup', 'weight_kg' => 100, 'reps' => 5], ['weight_kg' => $kg, 'reps' => 8]]]],
        ])->assertCreated()->json('data.session_id');
    }

    private function url(string $path = ''): string
    {
        return "/api/trainer/trainees/{$this->athlete->athlete->athlete_id}{$path}";
    }

    public function test_trainer_sees_workouts_sets_and_records(): void
    {
        $this->link();
        $this->log(60, 3);
        $latest = $this->log(50, 1);

        Sanctum::actingAs($this->trainer);
        $this->getJson($this->url('/workouts'))->assertOk()->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.session_id', $latest)->assertJsonPath('data.0.comments_count', 0);
        $this->getJson($this->url("/workouts/{$latest}"))->assertOk()
            ->assertJsonPath('data.exercises.0.sets.1.reps', 8)->assertJsonPath('data.comments', []);
        $this->getJson($this->url("/exercises/{$this->bench}/history"))->assertOk()->assertJsonCount(2, 'data.chart');

        // The best set is the heavier, older one; the 100 kg warm-up does not count.
        $board = $this->getJson($this->url())->assertOk()->assertJsonPath('data.training.total_workouts', 2)->json('data.records');
        $this->assertCount(1, $board);
        $this->assertEquals(60, $board[0]['best_set']['weight_kg']);
        $this->assertSame(now(config('fitsync.timezone'))->subDays(3)->subMinutes(60)->toDateString(), $board[0]['best_date']);
        $this->getJson('/api/trainer/trainees')->assertOk()->assertJsonPath('data.0.week.goal', 3);
    }

    public function test_comments_go_both_ways_and_notify(): void
    {
        $this->link();
        $id = $this->log(60, 1);

        Sanctum::actingAs($this->trainer);
        $this->postJson($this->url("/workouts/{$id}/comments"), ['content' => '  '])->assertStatus(422);
        $mine = $this->postJson($this->url("/workouts/{$id}/comments"), ['content' => 'Well done'])->assertCreated()->json('data.comment_id');
        $this->assertSame("/workouts/{$id}", UserNotification::where('user_id', $this->athlete->id)->latest('notification_id')->value('link'));

        Sanctum::actingAs($this->athlete);
        $this->getJson("/api/workouts/{$id}")->assertOk()->assertJsonPath('data.can_comment', true)
            ->assertJsonPath('data.comments.0.content', 'Well done')->assertJsonPath('data.comments.0.by_trainer', true);
        $this->postJson("/api/workouts/{$id}/comments", ['content' => 'Thanks'])->assertCreated();
        $link = UserNotification::where('user_id', $this->trainer->id)->latest('notification_id')->value('link');
        $this->assertSame("/trainees/{$this->athlete->athlete->athlete_id}/workouts/{$id}", $link);

        $this->deleteJson("/api/workout-comments/{$mine}")->assertNotFound(); // not theirs
        Sanctum::actingAs($this->trainer);
        $this->deleteJson("/api/workout-comments/{$mine}")->assertOk();
        $this->getJson($this->url('/workouts'))->assertJsonPath('data.0.comments_count', 1);
    }

    public function test_only_the_athletes_own_trainer_gets_in(): void
    {
        $id = $this->log(60, 1);
        $this->getJson("/api/workouts/{$id}")->assertJsonPath('data.can_comment', false);

        Sanctum::actingAs($this->trainer); // not linked
        foreach (['', '/workouts', "/workouts/{$id}", "/exercises/{$this->bench}/history"] as $path) {
            $this->getJson($this->url($path))->assertStatus(422);
        }
        $this->postJson($this->url("/workouts/{$id}/comments"), ['content' => 'Hi'])->assertStatus(422);

        // A trainer of another athlete cannot reach this workout through that athlete.
        $other = $this->makeAthleteUser();
        BookingService::link($other->athlete->trainers(), $this->trainer->trainer->trainer_id);
        $this->getJson("/api/trainer/trainees/{$other->athlete->athlete_id}/workouts/{$id}")->assertNotFound();

        Sanctum::actingAs($other);
        $this->postJson("/api/workouts/{$id}/comments", ['content' => 'Hi'])->assertNotFound();
    }
}
