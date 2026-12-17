<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\MembershipController;
use App\Models\AvailabilitySlot;
use App\Models\Gym;
use App\Models\GymMembership;
use App\Models\Payment;
use App\Models\User;
use App\Services\CheckInCode;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class VipMembershipTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $athlete;

    private Gym $gym;

    private AvailabilitySlot $class;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-06-01 12:00', 'Asia/Damascus'));
        $this->owner = $this->makeUser('gym_owner');
        $this->gym = Gym::create(['gym_owner_id' => $this->owner->gymOwner->gym_owner_id, 'name' => 'Iron', 'location' => 'Damascus', 'monthly_price' => 100000, 'vip_monthly_price' => 160000, 'is_active' => true]);
        $this->athlete = $this->makeAthleteUser();
        $this->class = $this->slot(['title' => 'Yoga', 'class_type' => 'yoga', 'price' => 12000, 'member_price' => 5000, 'capacity' => 5]);
    }

    private function slot(array $data = []): AvailabilitySlot
    {
        return $this->makeSlot(['gym_id' => $this->gym->gym_id], $data);
    }

    private function join(User $user, string $tier, string $type = 'monthly'): GymMembership
    {
        return MembershipController::createMembership($this->gym, $user->athlete, $type, tier: $tier);
    }

    private function book(User $user, AvailabilitySlot $slot, array $extra = []): TestResponse
    {
        Sanctum::actingAs($user->fresh());

        return $this->postJson('/api/bookings', ['slot_id' => $slot->slot_id, 'payment_method' => 'card', 'card' => $this->card()] + $extra);
    }

    public function test_each_person_sees_and_pays_their_own_price(): void
    {
        $member = $this->makeAthleteUser();
        $vip = $this->makeAthleteUser();
        $this->join($member, 'standard');
        $this->join($vip, 'vip');

        $this->getJson("/api/gyms/{$this->gym->gym_id}")->assertOk()
            ->assertJsonPath('data.slots.0.price', 12000)->assertJsonPath('data.my_membership', null)
            ->assertJsonCount(6, 'data.membership_options');

        foreach ([[$this->athlete, 12000, null], [$member, 5000, 'member'], [$vip, 0, 'vip']] as [$user, $price, $type]) {
            Sanctum::actingAs($user->fresh());
            foreach (['/api/classes' => 'data.0', "/api/gyms/{$this->gym->gym_id}" => 'data.slots.0'] as $url => $path) {
                $this->getJson($url)->assertOk()
                    ->assertJsonPath("{$path}.price", $price)
                    ->assertJsonPath("{$path}.full_price", 12000)
                    ->assertJsonPath("{$path}.price_type", $type);
            }
            $this->book($user, $this->class)->assertCreated()
                ->assertJsonPath('data.price', $price)->assertJsonPath('data.price_type', $type)->assertJsonPath('data.status', 'confirmed');
        }
        $this->assertSame(2, Payment::has('invoice')->count()); // nothing to invoice for the free place
    }

    public function test_gym_visits_are_part_of_every_membership_and_other_gyms_are_not(): void
    {
        $this->join($this->athlete, 'standard');
        $this->book($this->athlete, $this->slot(['price' => 9000]), ['payment_method' => 'cash'])
            ->assertCreated()->assertJsonPath('data.price', 0)->assertJsonPath('data.status', 'confirmed');

        $other = Gym::create(['gym_owner_id' => $this->owner->gymOwner->gym_owner_id, 'name' => 'Two', 'location' => 'Homs', 'monthly_price' => 1, 'is_active' => true]);
        $slot = $this->makeSlot(['gym_id' => $other->gym_id], ['title' => 'HIIT', 'price' => 7000, 'member_price' => 0, 'start_time' => now()->addDays(3), 'end_time' => now()->addDays(3)->addHour()]);
        $this->book($this->athlete, $slot)->assertCreated()->assertJsonPath('data.price', 7000);
    }

    public function test_membership_must_cover_the_day_of_the_class(): void
    {
        $this->join($this->athlete, 'vip'); // 1 to 30 June
        $at = fn (string $time) => $this->slot(['title' => 'Late', 'price' => 12000, 'start_time' => CarbonImmutable::parse($time, 'Asia/Damascus')->utc(), 'end_time' => CarbonImmutable::parse($time, 'Asia/Damascus')->addMinutes(30)->utc()]);

        $this->book($this->athlete, $at('2026-06-30 23:00'))->assertCreated()->assertJsonPath('data.price', 0);
        // 00:30 in Damascus is still 30 June in UTC.
        $this->book($this->athlete, $at('2026-07-01 00:30'))->assertCreated()->assertJsonPath('data.price', 12000);
    }

    public function test_never_charges_more_than_the_screen_showed(): void
    {
        $this->book($this->athlete, $this->class, ['expected_price' => 5000])->assertStatus(409);
        $this->assertSame(0, Payment::count());
        $this->book($this->athlete, $this->class, ['expected_price' => 12000])->assertCreated();
    }

    public function test_vip_members_are_first_on_the_waiting_list(): void
    {
        $this->class->update(['capacity' => 1]);
        $id = $this->book($this->athlete, $this->class)->json('data.booking_id');
        $normal = $this->makeAthleteUser();
        $vip = $this->makeAthleteUser();
        $this->join($vip, 'vip');

        foreach ([$normal, $vip] as $user) {
            Sanctum::actingAs($user->fresh());
            $this->postJson("/api/slots/{$this->class->slot_id}/waiting-list")->assertSuccessful();
        }
        $this->getJson('/api/waiting-list')->assertJsonPath('data.0.position', 1);
        Sanctum::actingAs($normal);
        $this->getJson('/api/waiting-list')->assertJsonPath('data.0.position', 2);

        Sanctum::actingAs($this->athlete);
        $this->postJson("/api/bookings/{$id}/cancel")->assertOk();
        Sanctum::actingAs($vip->fresh());
        $this->getJson('/api/waiting-list')->assertJsonPath('data.0.status', 'offered')->assertJsonPath('data.0.slot.price', 0);
    }

    public function test_buying_vip(): void
    {
        Sanctum::actingAs($this->athlete);
        $buy = ['gym_id' => $this->gym->gym_id, 'membership_type' => 'quarterly', 'tier' => 'vip', 'payment_method' => 'card', 'card' => $this->card()];
        $this->postJson('/api/memberships', $buy)->assertCreated()
            ->assertJsonPath('data.tier', 'vip')->assertJsonPath('data.price', 480000)->assertJsonPath('data.upgrade_price', null);
        $this->assertStringStartsWith('VIP quarterly membership', $this->getJson('/api/payments')->json('data.0.description'));

        $this->gym->update(['vip_monthly_price' => null]);
        $this->postJson('/api/memberships', $buy)->assertStatus(422);
        $this->getJson("/api/gyms/{$this->gym->gym_id}")->assertJsonCount(3, 'data.membership_options');
    }

    public function test_upgrade_charges_the_difference_for_the_days_left(): void
    {
        $old = $this->join($this->athlete, 'standard'); // 30 days
        $this->travelTo(CarbonImmutable::parse('2026-06-11 00:30', 'Asia/Damascus')); // 20 days left, today included
        Sanctum::actingAs($this->athlete);

        $this->getJson('/api/memberships')->assertJsonPath('data.0.upgrade_price', 40000);
        $url = "/api/memberships/{$old->membership_id}/upgrade";
        $this->postJson($url, ['expected_price' => 39000, 'card' => $this->card()])->assertStatus(409);
        $this->postJson($url, ['expected_price' => 40000, 'card' => $this->card('4000000000000002')])->assertStatus(402);
        $this->assertSame('active', $old->fresh()->status);

        $this->postJson($url, ['expected_price' => 40000, 'card' => $this->card()])->assertOk()
            ->assertJsonPath('data.tier', 'vip')->assertJsonPath('data.start_date', '2026-06-11')->assertJsonPath('data.end_date', '2026-06-30');
        $this->assertSame('upgraded', $old->fresh()->status);
        $this->postJson($url, ['expected_price' => 40000, 'card' => $this->card()])->assertStatus(409);
        $this->assertSame(1, Payment::count());
        $this->assertEquals(40000, Payment::first()->amount);

        $this->getJson("/api/gyms/{$this->gym->gym_id}")->assertJsonPath('data.my_membership.tier', 'vip');
        Sanctum::actingAs($this->makeAthleteUser());
        $this->postJson($url, ['expected_price' => 40000, 'card' => $this->card()])->assertNotFound();
    }

    public function test_desk_registers_upgrades_renews_and_checks_in(): void
    {
        Sanctum::actingAs($this->owner);
        $base = "/api/owner/gyms/{$this->gym->gym_id}";
        $id = $this->postJson("{$base}/memberships", ['email' => $this->athlete->email, 'membership_type' => 'monthly'])->assertCreated()
            ->assertJsonPath('data.tier', 'standard')->json('data.membership_id');
        $vip = $this->postJson("{$base}/memberships/{$id}/upgrade", ['expected_price' => 60000])->assertOk()->json('data.membership_id');
        $this->assertDatabaseHas('payments', ['membership_id' => $vip, 'amount' => 60000, 'method' => 'cash', 'confirmed_by_user_id' => $this->owner->id]);

        $this->postJson("{$base}/check-in", ['code' => app(CheckInCode::class)->make($this->athlete->athlete->athlete_id)])
            ->assertOk()->assertJsonPath('tier', 'vip');
        $this->getJson("{$base}/report")->assertOk()->assertJsonPath('new_memberships', 1)->assertJsonPath('vip_members', 1);

        $this->postJson("{$base}/memberships/{$vip}/renew")->assertSuccessful()
            ->assertJsonPath('data.tier', 'vip')->assertJsonPath('data.price', 160000)->assertJsonPath('data.start_date', '2026-07-01');

        $stranger = $this->makeUser('gym_owner');
        Sanctum::actingAs($stranger);
        $this->postJson("{$base}/memberships/{$vip}/upgrade", ['expected_price' => 60000])->assertNotFound();
    }

    public function test_gym_sets_the_prices(): void
    {
        Sanctum::actingAs($this->owner);
        $url = "/api/owner/gyms/{$this->gym->gym_id}";
        $this->putJson($url, ['vip_monthly_price' => 90000])->assertStatus(422);
        $this->putJson($url, ['monthly_price' => 170000])->assertStatus(422);
        $this->putJson($url, ['vip_monthly_price' => null])->assertOk()->assertJsonPath('data.vip_monthly_price', null);

        $slot = ['gym_id' => $this->gym->gym_id, 'start_time' => now()->addDays(4)->toIso8601String(), 'end_time' => now()->addDays(4)->addHour()->toIso8601String(), 'session_mode' => 'in_person', 'capacity' => 5, 'price' => 9000, 'member_price' => 0];
        $id = $this->postJson('/api/slots', $slot + ['title' => 'Boxing', 'class_type' => 'boxing'])->assertCreated()->assertJsonPath('data.0.member_price', 0)->json('data.0.slot_id');
        $this->putJson("/api/slots/{$id}", ['capacity' => 6])->assertOk()->assertJsonPath('data.member_price', 0);
        $this->putJson("/api/slots/{$id}", ['title' => null])->assertOk()->assertJsonPath('data.member_price', null);
    }
}
