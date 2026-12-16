<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class WaterTest extends TestCase
{
    use RefreshDatabase;

    public function test_water_is_kept_per_account_and_day(): void
    {
        $now = now(config('fitsync.timezone'));
        [$today, $yesterday, $tomorrow] = [$now->toDateString(), $now->copy()->subDay()->toDateString(), $now->copy()->addDay()->toDateString()];
        Sanctum::actingAs($this->makeAthleteUser());

        $this->getJson("/api/water?date={$today}")->assertOk()->assertExactJson(['date' => $today, 'ml' => 0]);
        $this->postJson('/api/water', ['date' => $today, 'ml' => 250])->assertOk()->assertJsonPath('ml', 250);
        $this->postJson('/api/water', ['date' => $today, 'ml' => 500])->assertJsonPath('ml', 750);
        $this->getJson("/api/water?date={$yesterday}")->assertJsonPath('ml', 0);
        $this->postJson('/api/water', ['date' => $tomorrow, 'ml' => 250])->assertStatus(422);
        $this->postJson('/api/water', ['date' => $today, 'ml' => -250])->assertStatus(422);

        // Old numbers from a phone: the higher one wins.
        $this->postJson('/api/water/import', ['days' => [['date' => $today, 'ml' => 500], ['date' => $yesterday, 'ml' => 2000]]])->assertOk();
        $this->getJson("/api/water?date={$today}")->assertJsonPath('ml', 750);
        $this->getJson("/api/water?date={$yesterday}")->assertJsonPath('ml', 2000);

        $this->deleteJson("/api/water?date={$today}")->assertOk()->assertJsonPath('ml', 0);

        Sanctum::actingAs($this->makeAthleteUser());
        $this->getJson("/api/water?date={$yesterday}")->assertJsonPath('ml', 0);
        Sanctum::actingAs($this->makeTrainer());
        $this->getJson("/api/water?date={$today}")->assertForbidden();
    }
}
