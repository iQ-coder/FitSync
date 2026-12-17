<?php

namespace Tests\Feature;

use App\Models\TrainingPlan;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\BookingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TrainerRequestTest extends TestCase
{
    use RefreshDatabase;

    private User $trainer;

    private User $athlete;

    protected function setUp(): void
    {
        parent::setUp();
        $this->trainer = $this->makeTrainer();
        $this->athlete = $this->makeAthleteUser();
    }

    private function ask(): \Illuminate\Testing\TestResponse
    {
        Sanctum::actingAs($this->trainer);

        return $this->postJson('/api/trainer/trainees', ['email' => $this->athlete->email]);
    }

    private function traineeUrl(): string
    {
        return "/api/trainer/trainees/{$this->athlete->athlete->athlete_id}";
    }

    private function mine(string $end = ''): string
    {
        return "/api/my-trainers/{$this->trainer->trainer->trainer_id}{$end}";
    }

    public function test_trainer_sees_nothing_until_the_athlete_accepts(): void
    {
        $this->ask()->assertCreated();
        $this->ask()->assertStatus(422); // already asked

        $list = $this->getJson('/api/trainer/trainees')->assertOk()->assertJsonCount(0, 'data')->assertJsonCount(1, 'requests');
        $this->assertSame(['email', 'asked_on'], array_keys($list->json('requests.0')));
        $this->getJson($this->traineeUrl())->assertStatus(422);
        $this->getJson($this->traineeUrl().'/workouts')->assertStatus(422);
        $this->postJson('/api/messages', ['receiver_id' => $this->athlete->id, 'content' => 'Hi'])->assertForbidden();
        $this->assertNotContains($this->athlete->id, array_column($this->getJson('/api/contacts')->assertOk()->json('data'), 'id'));

        Sanctum::actingAs($this->athlete);
        $this->getJson('/api/my-trainers')->assertOk()->assertJsonPath('data.0.status', 'pending');
        $this->assertTrue(UserNotification::where('user_id', $this->athlete->id)->where('title', 'A trainer wants to add you')->exists());
        $this->postJson($this->mine('/accept'))->assertOk();
        $this->postJson($this->mine('/accept'))->assertNotFound(); // only once

        Sanctum::actingAs($this->trainer);
        $this->getJson($this->traineeUrl())->assertOk();
        $this->getJson('/api/trainer/trainees')->assertJsonCount(1, 'data')->assertJsonCount(0, 'requests');
        $this->ask()->assertStatus(422); // already a trainee
    }

    public function test_declined_trainer_waits_a_week_to_ask_again(): void
    {
        $this->ask()->assertCreated();
        Sanctum::actingAs($this->athlete);
        $this->deleteJson($this->mine())->assertOk();
        $this->getJson('/api/my-trainers')->assertJsonCount(0, 'data');
        $this->postJson($this->mine('/accept'))->assertNotFound();

        $this->ask()->assertStatus(422);
        $this->getJson($this->traineeUrl())->assertStatus(422);
        $this->travel(8)->days();
        $this->ask()->assertCreated();
        $this->getJson($this->traineeUrl())->assertStatus(422);
    }

    public function test_athlete_can_stop_sharing_and_a_new_booking_shares_again(): void
    {
        $relation = fn () => $this->athlete->athlete->trainers();
        BookingService::link($relation(), $this->trainer->trainer->trainer_id);
        $plan = TrainingPlan::create(['athlete_id' => $this->athlete->athlete->athlete_id, 'trainer_id' => $this->trainer->trainer->trainer_id, 'title' => 'Plan',
            'duration_weeks' => 4, 'difficulty' => 'beginner', 'status' => 'active', 'start_date' => now()->toDateString(), 'end_date' => now()->addWeeks(4)->toDateString()]);

        Sanctum::actingAs($this->athlete);
        $this->deleteJson($this->mine())->assertOk();
        $this->getJson('/api/training-plans')->assertJsonCount(1, 'data'); // the athlete keeps the plan

        Sanctum::actingAs($this->trainer);
        $this->getJson($this->traineeUrl())->assertStatus(422);
        $this->getJson('/api/trainer/trainees')->assertJsonCount(0, 'data');
        $this->putJson("/api/trainer/plans/{$plan->training_plan_id}", ['title' => 'New'])->assertStatus(422);

        BookingService::link($relation(), $this->trainer->trainer->trainer_id); // what a booking does
        $this->getJson($this->traineeUrl())->assertOk();
    }

    public function test_nobody_can_answer_for_another_athlete(): void
    {
        $this->ask()->assertCreated();
        Sanctum::actingAs($this->makeAthleteUser());
        $this->postJson($this->mine('/accept'))->assertNotFound();
        $this->deleteJson($this->mine())->assertNotFound();
        Sanctum::actingAs($this->trainer);
        $this->postJson($this->mine('/accept'))->assertForbidden();
    }
}
