<?php

namespace Tests\Feature;

use App\Models\NutritionPlan;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\BookingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class NutritionistRequestTest extends TestCase
{
    use RefreshDatabase;

    private User $nutritionist;

    private User $athlete;

    protected function setUp(): void
    {
        parent::setUp();
        $this->nutritionist = $this->makeNutritionist();
        $this->athlete = $this->makeAthleteUser();
    }

    private function ask(): \Illuminate\Testing\TestResponse
    {
        Sanctum::actingAs($this->nutritionist);

        return $this->postJson('/api/nutritionist/clients', ['email' => $this->athlete->email]);
    }

    private function clientUrl(): string
    {
        return "/api/nutritionist/clients/{$this->athlete->athlete->athlete_id}";
    }

    private function mealsUrl(): string
    {
        return "/api/nutritionist/athletes/{$this->athlete->athlete->athlete_id}/meal-logs?date=".now(config('meal_tracking.timezone'))->toDateString();
    }

    private function mine(string $end = ''): string
    {
        return "/api/my-nutritionists/{$this->nutritionist->nutritionist->nutritionist_id}{$end}";
    }

    public function test_nutritionist_sees_nothing_until_the_athlete_accepts(): void
    {
        $this->ask()->assertCreated();
        $this->ask()->assertStatus(422); // already asked

        $list = $this->getJson('/api/nutritionist/clients')->assertOk()->assertJsonCount(0, 'data')->assertJsonCount(1, 'requests');
        $this->assertSame(['email', 'asked_on'], array_keys($list->json('requests.0')));
        $this->getJson($this->clientUrl())->assertStatus(422);
        $this->getJson($this->mealsUrl())->assertForbidden();
        $this->postJson('/api/messages', ['receiver_id' => $this->athlete->id, 'content' => 'Hi'])->assertForbidden();
        $this->assertNotContains($this->athlete->id, array_column($this->getJson('/api/contacts')->assertOk()->json('data'), 'id'));

        Sanctum::actingAs($this->athlete);
        $this->getJson('/api/my-nutritionists')->assertOk()->assertJsonPath('data.0.status', 'pending');
        $this->getJson('/api/my-trainers')->assertOk()->assertJsonCount(0, 'data');
        $this->assertTrue(UserNotification::where('user_id', $this->athlete->id)->where('title', 'A nutritionist wants to add you')->exists());
        $this->postJson($this->mine('/accept'))->assertOk();
        $this->postJson($this->mine('/accept'))->assertNotFound(); // only once

        Sanctum::actingAs($this->nutritionist);
        $this->getJson($this->clientUrl())->assertOk();
        $this->getJson($this->mealsUrl())->assertOk();
        $this->getJson('/api/nutritionist/clients')->assertJsonCount(1, 'data')->assertJsonCount(0, 'requests');
        $this->ask()->assertStatus(422); // already a client
    }

    public function test_declined_nutritionist_waits_a_week_to_ask_again(): void
    {
        $this->ask()->assertCreated();
        Sanctum::actingAs($this->athlete);
        $this->deleteJson($this->mine())->assertOk();
        $this->postJson($this->mine('/accept'))->assertNotFound();

        $this->ask()->assertStatus(422);
        $this->travel(8)->days();
        $this->ask()->assertCreated();
        $this->getJson($this->clientUrl())->assertStatus(422);
    }

    public function test_stopping_hides_meals_even_with_an_active_plan(): void
    {
        $id = $this->nutritionist->nutritionist->nutritionist_id;
        $relation = fn () => $this->athlete->athlete->nutritionists();
        BookingService::link($relation(), $id);
        $plan = NutritionPlan::create(['athlete_id' => $this->athlete->athlete->athlete_id, 'nutritionist_id' => $id, 'title' => 'Plan',
            'daily_calories_target' => 2000, 'plan_duration_type' => 'weekly', 'is_active' => true,
            'start_date' => now()->subDay()->toDateString(), 'end_date' => now()->addDays(5)->toDateString()]);

        Sanctum::actingAs($this->athlete);
        $this->deleteJson($this->mine())->assertOk();
        $this->getJson('/api/nutrition-plans')->assertJsonCount(1, 'data'); // the athlete keeps the plan

        Sanctum::actingAs($this->nutritionist);
        $this->getJson($this->mealsUrl())->assertForbidden();
        $this->getJson($this->clientUrl())->assertStatus(422);
        $this->putJson("/api/nutritionist/plans/{$plan->nutrition_plan_id}", ['title' => 'New'])->assertStatus(422);

        BookingService::link($relation(), $id); // what a booking does
        $this->getJson($this->mealsUrl())->assertOk();
        $this->putJson("/api/nutritionist/plans/{$plan->nutrition_plan_id}", ['title' => 'New'])->assertOk();
    }

    public function test_nobody_can_answer_for_another_athlete(): void
    {
        $this->ask()->assertCreated();
        Sanctum::actingAs($this->makeAthleteUser());
        $this->postJson($this->mine('/accept'))->assertNotFound();
        $this->deleteJson($this->mine())->assertNotFound();
        Sanctum::actingAs($this->nutritionist);
        $this->postJson($this->mine('/accept'))->assertForbidden();
    }
}
