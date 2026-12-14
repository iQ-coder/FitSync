<?php

namespace Tests\Feature;

use App\Models\Gym;
use App\Models\GymMembership;
use App\Models\User;
use App\Services\CheckInCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class GymTest extends TestCase
{
    use RefreshDatabase;

    private function ownerWithGym(): array
    {
        $owner = $this->makeUser('gym_owner');
        Sanctum::actingAs($owner);

        $gymId = $this->postJson('/api/owner/gyms', [
            'name' => 'Test Gym',
            'location' => 'Damascus',
            'capacity' => 50,
            'session_price' => 10000,
            'monthly_price' => 100000,
        ])->assertCreated()->json('data.gym_id');

        return [$owner, Gym::find($gymId)];
    }

    public function test_owner_manages_only_own_gyms(): void
    {
        [, $gym] = $this->ownerWithGym();

        Sanctum::actingAs($this->makeUser('gym_owner'));
        $this->getJson("/api/owner/gyms/{$gym->gym_id}/equipment")->assertNotFound();
        $this->putJson("/api/owner/gyms/{$gym->gym_id}", ['name' => 'Hacked'])->assertNotFound();

        Sanctum::actingAs($this->makeAthleteUser());
        $this->getJson('/api/owner/gyms')->assertForbidden();
    }

    public function test_athlete_buys_membership_with_card_and_checks_in(): void
    {
        [$owner, $gym] = $this->ownerWithGym();
        $athlete = $this->makeAthleteUser();
        Sanctum::actingAs($athlete);

        $this->postJson('/api/memberships', [
            'gym_id' => $gym->gym_id,
            'membership_type' => 'quarterly',
            'payment_method' => 'card',
            'card' => $this->card(),
        ])->assertCreated()
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.price', 300000);

        $code = $this->getJson('/api/check-in-code')->assertOk()->json('code');

        Sanctum::actingAs($owner);
        $this->postJson("/api/owner/gyms/{$gym->gym_id}/check-in", ['code' => $code])
            ->assertOk()
            ->assertJsonPath('access', 'granted')
            ->assertJsonPath('member', $athlete->name);

        $this->getJson("/api/owner/gyms/{$gym->gym_id}/attendance")->assertOk()->assertJsonCount(1, 'data');

        $report = $this->getJson("/api/owner/gyms/{$gym->gym_id}/report")->assertOk();
        $this->assertSame(1, $report->json('attendance_total'));
        $this->assertEquals(300000, $report->json('revenue_memberships'));
        $this->assertSame(1, $report->json('active_members'));
    }

    public function test_check_in_refuses_forged_old_and_unpaid_codes(): void
    {
        [$owner, $gym] = $this->ownerWithGym();
        $athlete = $this->makeAthleteUser();
        $codes = app(CheckInCode::class);
        $athleteId = $athlete->athlete->athlete_id;

        Sanctum::actingAs($owner);
        $url = "/api/owner/gyms/{$gym->gym_id}/check-in";

        // No membership at all.
        $this->postJson($url, ['code' => $codes->make($athleteId)])
            ->assertForbidden()
            ->assertJsonPath('access', 'denied');

        // Expired membership.
        GymMembership::create([
            'athlete_id' => $athleteId,
            'gym_id' => $gym->gym_id,
            'membership_type' => 'monthly',
            'price' => 100000,
            'start_date' => now()->subMonths(2)->toDateString(),
            'end_date' => now()->subMonth()->toDateString(),
            'status' => 'active',
        ]);
        $this->postJson($url, ['code' => $codes->make($athleteId)])->assertForbidden();

        // Old window (screenshot) and forged signature.
        $this->postJson($url, ['code' => $codes->make($athleteId, $codes->window() - 5)])->assertStatus(422);
        $this->postJson($url, ['code' => $athleteId.'.'.$codes->window().'.'.str_repeat('a', 64)])->assertStatus(422);
        $this->postJson($url, ['code' => 'garbage'])->assertStatus(422);
    }

    public function test_cash_membership_activates_after_owner_confirms(): void
    {
        [$owner, $gym] = $this->ownerWithGym();
        $athlete = $this->makeAthleteUser();
        Sanctum::actingAs($athlete);

        $id = $this->postJson('/api/memberships', [
            'gym_id' => $gym->gym_id,
            'membership_type' => 'monthly',
            'payment_method' => 'cash',
        ])->assertCreated()->assertJsonPath('data.status', 'pending')->json('data.membership_id');

        $this->postJson('/api/memberships', [
            'gym_id' => $gym->gym_id,
            'membership_type' => 'monthly',
            'payment_method' => 'cash',
        ])->assertStatus(409);

        Sanctum::actingAs($owner);
        $this->postJson("/api/owner/gyms/{$gym->gym_id}/memberships/{$id}/confirm-payment")->assertOk();
        $this->assertSame('active', GymMembership::find($id)->status);
        $this->postJson("/api/owner/gyms/{$gym->gym_id}/memberships/{$id}/confirm-payment")->assertStatus(409);
    }

    public function test_renewal_starts_after_current_period(): void
    {
        [$owner, $gym] = $this->ownerWithGym();
        $athlete = $this->makeAthleteUser();

        $first = $this->postJson("/api/owner/gyms/{$gym->gym_id}/memberships", [
            'email' => $athlete->email,
            'membership_type' => 'monthly',
        ])->assertCreated()->json('data');

        $renewed = $this->postJson("/api/owner/gyms/{$gym->gym_id}/memberships/{$first['membership_id']}/renew")
            ->assertCreated()
            ->json('data');

        $this->assertSame(
            \Carbon\Carbon::parse($first['end_date'])->addDay()->toDateString(),
            $renewed['start_date']
        );
    }

    public function test_trainers_equipment_and_maintenance(): void
    {
        [, $gym] = $this->ownerWithGym();
        $trainer = $this->makeTrainer();
        $base = "/api/owner/gyms/{$gym->gym_id}";

        $this->postJson("{$base}/trainers", ['email' => $trainer->email, 'employment_type' => 'part_time'])->assertCreated();
        $this->postJson("{$base}/trainers", ['email' => 'nobody@example.test', 'employment_type' => 'part_time'])->assertNotFound();
        $this->getJson("{$base}/trainers")->assertOk()->assertJsonCount(1, 'data');

        $equipmentId = $this->postJson("{$base}/equipment", ['name' => 'Treadmill', 'type' => 'cardio'])
            ->assertCreated()
            ->json('data.equipment_id');

        $this->postJson("{$base}/equipment/{$equipmentId}/maintenance", [
            'scheduled_date' => now()->addWeek()->toDateString(),
            'repeat_every_days' => 30,
            'occurrences' => 3,
        ])->assertCreated()->assertJsonCount(3, 'data.maintenance');

        $this->assertSame(3, $this->getJson("{$base}/report")->json('upcoming_maintenance'));
    }

    public function test_public_directory_lists_only_active_gyms(): void
    {
        [, $gym] = $this->ownerWithGym();
        Gym::create(['gym_owner_id' => $gym->gym_owner_id, 'name' => 'Closed', 'location' => 'x', 'capacity' => 1, 'session_price' => 0, 'monthly_price' => 0, 'is_active' => false]);

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/gyms')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson("/api/gyms/{$gym->gym_id}")->assertOk()->assertJsonPath('data.name', 'Test Gym');
    }
}
