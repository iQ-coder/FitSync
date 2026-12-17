<?php

namespace Tests\Feature;

use App\Models\AvailabilitySlot;
use App\Models\User;
use App\Models\UserNotification;
use App\Models\WaitlistEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class WaitingListTest extends TestCase
{
    use RefreshDatabase;

    private User $trainer;

    private AvailabilitySlot $slot;

    private User $first;

    private int $bookingId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->trainer = $this->makeTrainer();
        $this->slot = $this->makeSlot(['trainer_id' => $this->trainer->trainer->trainer_id], ['start_time' => now()->addDays(2), 'end_time' => now()->addDays(2)->addHour()]);
        $this->first = $this->makeAthleteUser();
        $this->bookingId = $this->book($this->first)->assertCreated()->json('data.booking_id');
    }

    private function book(User $user, ?AvailabilitySlot $slot = null): TestResponse
    {
        Sanctum::actingAs($user);

        return $this->postJson('/api/bookings', ['slot_id' => ($slot ?? $this->slot)->slot_id, 'payment_method' => 'card', 'card' => $this->card()]);
    }

    private function wait(User $user): TestResponse
    {
        Sanctum::actingAs($user);

        return $this->postJson("/api/slots/{$this->slot->slot_id}/waiting-list");
    }

    private function cancelFirst(): void
    {
        Sanctum::actingAs($this->first);
        $this->postJson("/api/bookings/{$this->bookingId}/cancel")->assertOk();
    }

    private function mine(User $user): array
    {
        Sanctum::actingAs($user);

        return $this->getJson('/api/waiting-list')->assertOk()->json('data');
    }

    public function test_free_seat_is_held_for_the_first_in_line(): void
    {
        [$a, $b, $outsider] = [$this->makeAthleteUser(), $this->makeAthleteUser(), $this->makeAthleteUser()];
        $this->wait($this->first)->assertStatus(409); // already booked
        $this->wait($a)->assertCreated();
        $this->wait($a)->assertStatus(409);
        $this->wait($b)->assertCreated();
        $this->assertSame(2, $this->mine($b)[0]['position']);

        $this->cancelFirst();
        $this->assertSame('offered', $this->mine($a)[0]['status']);
        $this->assertSame(1, $this->mine($b)[0]['position']);
        $this->assertTrue(UserNotification::where('user_id', $a->id)->where('title', 'A seat is free for you')->exists());

        // Nobody else can take the held seat.
        $this->book($outsider)->assertStatus(409);
        $this->book($b)->assertStatus(409);
        $this->assertSame(1, $this->slot->fresh()->booked_count);

        $this->book($a)->assertCreated();
        $this->assertSame(1, $this->slot->fresh()->booked_count);
        $this->assertSame([], $this->mine($a));
        $this->assertSame('waiting', $this->mine($b)[0]['status']);
    }

    public function test_unused_offer_goes_to_the_next_and_then_to_everybody(): void
    {
        [$a, $b, $c] = [$this->makeAthleteUser(), $this->makeAthleteUser(), $this->makeAthleteUser()];
        $this->wait($a);
        $this->wait($b);
        $this->cancelFirst();

        $this->travel(119)->minutes();
        $this->artisan('reminders:send')->assertSuccessful();
        $this->assertCount(1, $this->mine($a));
        $this->travel(2)->minutes();
        $this->assertSame([], $this->mine($a)); // gone even before the scheduler runs
        $this->artisan('reminders:send')->assertSuccessful();
        $this->assertSame('offered', $this->mine($b)[0]['status']);
        $this->book($a)->assertStatus(409);

        // Leaving gives the held seat back; with nobody in line it is open to all.
        Sanctum::actingAs($b);
        $this->deleteJson("/api/slots/{$this->slot->slot_id}/waiting-list")->assertOk();
        $this->deleteJson("/api/slots/{$this->slot->slot_id}/waiting-list")->assertNotFound();
        $this->assertSame(0, $this->slot->fresh()->booked_count);
        $this->wait($c)->assertStatus(409); // there is a free seat
        $this->book($c)->assertCreated();
    }

    public function test_somebody_with_another_session_at_that_time_is_passed_over(): void
    {
        [$a, $b] = [$this->makeAthleteUser(), $this->makeAthleteUser()];
        $this->wait($a);
        $this->wait($b);
        $other = $this->makeSlot(['trainer_id' => $this->makeTrainer()->trainer->trainer_id], ['start_time' => $this->slot->start_time, 'end_time' => $this->slot->end_time]);
        $this->book($a, $other)->assertCreated();

        $this->cancelFirst();
        $this->assertSame('offered', $this->mine($b)[0]['status']);
        $this->assertSame('waiting', $this->mine($a)[0]['status']);
    }

    public function test_more_seats_and_cancelled_sessions(): void
    {
        [$a, $b] = [$this->makeAthleteUser(), $this->makeAthleteUser()];
        $this->wait($a);
        $this->wait($b);

        Sanctum::actingAs($this->trainer);
        $this->putJson("/api/slots/{$this->slot->slot_id}", ['capacity' => 2])->assertOk();
        $this->assertSame('offered', $this->mine($a)[0]['status']);
        Sanctum::actingAs($this->trainer);
        $this->getJson('/api/slots')->assertJsonPath('data.0.held_count', 1)->assertJsonPath('data.0.waiting_count', 1);

        $this->deleteJson("/api/slots/{$this->slot->slot_id}")->assertOk();
        $this->assertSame(0, WaitlistEntry::open()->count());
        $this->assertFalse(UserNotification::where('user_id', $b->id)->where('title', 'A seat is free for you')->exists());
        $this->assertTrue(UserNotification::where('user_id', $b->id)->where('title', 'Session cancelled')->exists());
    }

    public function test_declined_card_keeps_the_held_seat(): void
    {
        $a = $this->makeAthleteUser();
        $this->wait($a);
        $this->cancelFirst();
        Sanctum::actingAs($a);
        $this->postJson('/api/bookings', ['slot_id' => $this->slot->slot_id, 'payment_method' => 'card', 'card' => $this->card('4000000000000002')])->assertStatus(402);
        $this->assertSame('offered', $this->mine($a)[0]['status']);
        $this->book($a)->assertCreated();
    }
}
