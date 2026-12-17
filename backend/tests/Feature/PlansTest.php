<?php

namespace Tests\Feature;

use App\Models\Exercise;
use App\Models\NutritionPlan;
use App\Models\Reminder;
use App\Models\TrainingLog;
use App\Models\UserNotification;
use App\Services\ReminderDispatcher;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PlansTest extends TestCase
{
    use RefreshDatabase;

    private function exercise(): Exercise
    {
        return Exercise::create(['name' => 'Squat', 'muscle_group' => 'legs']);
    }

    public function test_trainer_builds_plan_and_athlete_logs_it(): void
    {
        $trainer = $this->makeTrainer();
        $athlete = $this->makeAthleteUser();
        $exercise = $this->exercise();
        $today = now(config('fitsync.timezone'));

        Sanctum::actingAs($trainer);

        $plan = [
            'athlete_id' => $athlete->athlete->athlete_id,
            'title' => 'Strength block',
            'duration_weeks' => 4,
            'difficulty' => 'beginner',
            'start_date' => $today->toDateString(),
            'exercises' => [[
                'exercise_id' => $exercise->exercise_id,
                'day_of_week' => $today->dayOfWeekIso,
                'sets' => 3,
                'reps' => 10,
            ]],
        ];

        // The athlete must be a trainee first.
        $this->postJson('/api/trainer/plans', $plan)->assertStatus(422);
        $this->postJson('/api/trainer/trainees', ['email' => $athlete->email])->assertCreated();
        $this->postJson('/api/trainer/plans', $plan)->assertStatus(422); // the athlete has not accepted yet
        Sanctum::actingAs($athlete);
        $this->postJson("/api/my-trainers/{$trainer->trainer->trainer_id}/accept")->assertOk();
        Sanctum::actingAs($trainer);

        // Mandatory fields are validated.
        $this->postJson('/api/trainer/plans', array_merge($plan, ['exercises' => []]))->assertStatus(422);
        $this->postJson('/api/trainer/plans', array_merge($plan, ['exercises' => [['exercise_id' => $exercise->exercise_id, 'day_of_week' => 9, 'sets' => 3, 'reps' => 10]]]))
            ->assertStatus(422);

        $this->postJson('/api/trainer/plans', $plan)->assertCreated();
        $this->assertTrue(UserNotification::where('user_id', $athlete->id)->where('title', 'New training plan')->exists());

        Sanctum::actingAs($athlete);
        $planId = $this->getJson('/api/training-plans')->assertOk()->assertJsonCount(1, 'data')->json('data.0.training_plan_id');

        $day = $this->getJson("/api/training-plans/{$planId}/day")->assertOk()->assertJsonPath('in_plan', true);
        $planExerciseId = $day->json('data.0.plan_exercise_id');

        $payload = ['plan_exercise_id' => $planExerciseId, 'completed_date' => $today->toDateString(), 'is_completed' => true];
        $this->postJson('/api/training-logs', $payload)->assertOk();
        $this->postJson('/api/training-logs', array_merge($payload, ['is_completed' => false]))->assertOk();
        $this->assertSame(1, TrainingLog::count());
        $this->assertFalse((bool) TrainingLog::first()->is_completed);

        // Future dates are refused.
        $this->postJson('/api/training-logs', array_merge($payload, ['completed_date' => $today->copy()->addDays(2)->toDateString()]))
            ->assertStatus(422);

        // Someone else cannot log on this plan.
        Sanctum::actingAs($this->makeAthleteUser());
        $this->postJson('/api/training-logs', $payload)->assertNotFound();
        $this->getJson("/api/training-plans/{$planId}/day")->assertNotFound();

        // Trainer sees the progress.
        Sanctum::actingAs($trainer);
        $this->getJson('/api/trainer/trainees/'.$athlete->athlete->athlete_id)->assertOk();
    }

    public function test_unverified_trainer_cannot_publish_plans(): void
    {
        Sanctum::actingAs($this->makeTrainer(false));
        $this->postJson('/api/trainer/plans', [])->assertForbidden();
        $this->getJson('/api/trainer/plans')->assertOk();
    }

    public function test_nutrition_plan_creates_reminders_and_replaces_old_plan(): void
    {
        $nutritionist = $this->makeNutritionist();
        $athlete = $this->makeAthleteUser();
        $tz = config('fitsync.timezone');
        $start = now($tz)->toDateString();

        Sanctum::actingAs($admin = $this->makeUser('admin'));
        $distributorId = $this->postJson('/api/admin/distributors', ['name' => 'Good Pharma', 'approval_status' => 'approved'])
            ->assertCreated()->json('data.distributor_id');
        $supplementId = $this->postJson('/api/admin/supplements', [
            'distributor_id' => $distributorId,
            'name' => 'Whey',
            'expiry_date' => now()->addYear()->toDateString(),
        ])->assertCreated()->json('data.supplement_id');

        Sanctum::actingAs($nutritionist);
        $this->postJson('/api/nutritionist/clients', ['email' => $athlete->email])->assertCreated();
        Sanctum::actingAs($athlete);
        $this->postJson("/api/my-nutritionists/{$nutritionist->nutritionist->nutritionist_id}/accept")->assertOk();
        Sanctum::actingAs($nutritionist);

        $plan = fn (string $title) => [
            'athlete_id' => $athlete->athlete->athlete_id,
            'title' => $title,
            'daily_calories_target' => 2500,
            'plan_duration_type' => 'weekly',
            'start_date' => $start,
            'meals' => [
                ['meal_type' => 'breakfast', 'name' => 'Oats', 'calories' => 500, 'scheduled_time' => '08:00'],
                ['meal_type' => 'lunch', 'name' => 'Chicken rice', 'calories' => 800],
            ],
            'supplements' => [
                ['supplement_id' => $supplementId, 'dosage' => '30 g', 'frequency' => 'daily', 'remind_time' => '18:00'],
            ],
        ];

        $first = $this->postJson('/api/nutritionist/plans', $plan('Week 1'))->assertCreated()->json('data.nutrition_plan_id');
        $this->assertSame(2, Reminder::where('nutrition_plan_id', $first)->count());

        $second = $this->postJson('/api/nutritionist/plans', $plan('Week 1 v2'))->assertCreated()->json('data.nutrition_plan_id');
        $this->assertFalse(NutritionPlan::find($first)->is_active);
        $this->assertTrue(NutritionPlan::find($second)->is_active);

        // At 08:00 only the active plan's meal reminder fires, once.
        $at = CarbonImmutable::parse("{$start} 08:00", $tz);
        $dispatcher = app(ReminderDispatcher::class);
        $this->assertSame(1, $dispatcher->dispatch($at));
        $this->assertSame(0, $dispatcher->dispatch($at->addMinute()));
        $this->assertSame(1, UserNotification::where('user_id', $athlete->id)->where('type', 'reminder')->count());

        Sanctum::actingAs($athlete);
        $this->getJson('/api/nutrition-plans')->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_reminders_crud_and_dispatch_window(): void
    {
        $athlete = $this->makeAthleteUser();
        Sanctum::actingAs($athlete);
        $tz = config('fitsync.timezone');
        $today = now($tz);

        $this->postJson('/api/reminders', ['title' => 'x', 'reminder_type' => 'custom', 'remind_time' => '25:00', 'recurrence' => 'daily'])
            ->assertStatus(422);
        $this->postJson('/api/reminders', ['title' => 'x', 'reminder_type' => 'custom', 'remind_time' => '10:00', 'recurrence' => 'once'])
            ->assertStatus(422);

        $id = $this->postJson('/api/reminders', [
            'title' => 'Drink water',
            'reminder_type' => 'custom',
            'remind_time' => '10:00',
            'recurrence' => 'once',
            'remind_date' => $today->toDateString(),
        ])->assertCreated()->json('data.reminder_id');

        $dispatcher = app(ReminderDispatcher::class);
        $at = CarbonImmutable::parse($today->toDateString().' 10:00', $tz);

        $this->assertSame(0, $dispatcher->dispatch($at->subMinute()));
        $this->assertSame(1, $dispatcher->dispatch($at->addSeconds(30)));
        $this->assertFalse(Reminder::find($id)->is_active);

        Sanctum::actingAs($this->makeAthleteUser());
        $this->deleteJson("/api/reminders/{$id}")->assertNotFound();

        Sanctum::actingAs($athlete);
        $this->deleteJson("/api/reminders/{$id}")->assertSuccessful();
    }
}
