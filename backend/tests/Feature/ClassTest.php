<?php

namespace Tests\Feature;

use App\Models\Gym;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ClassTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Gym $gym;

    private User $coach;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = $this->makeUser('gym_owner');
        $this->gym = Gym::create(['gym_owner_id' => $this->owner->gymOwner->gym_owner_id, 'name' => 'Iron', 'location' => 'Damascus', 'capacity' => 50,
            'session_price' => 10000, 'monthly_price' => 100000, 'is_active' => true]);
        $this->coach = $this->makeTrainer();
        $this->gym->trainers()->attach($this->coach->trainer->trainer_id, ['hire_date' => now()->toDateString(), 'employment_type' => 'full_time', 'status' => 'active']);
    }

    private function payload(array $more = []): array
    {
        return $more + [
            'gym_id' => $this->gym->gym_id, 'session_mode' => 'in_person', 'capacity' => 10,
            'start_time' => now()->addDays(2)->setTime(10, 0)->toIso8601String(), 'end_time' => now()->addDays(2)->setTime(11, 0)->toIso8601String(),
            'title' => 'Morning Yoga', 'class_type' => 'yoga', 'room' => 'Studio', 'coach_trainer_id' => $this->coach->trainer->trainer_id,
        ];
    }

    public function test_gym_publishes_a_weekly_class_and_athletes_find_and_book_it(): void
    {
        Sanctum::actingAs($this->owner);
        $this->postJson('/api/slots', $this->payload(['class_type' => null]))->assertStatus(422);
        $this->postJson('/api/slots', $this->payload(['coach_trainer_id' => $this->makeTrainer()->trainer->trainer_id]))->assertStatus(422); // not at this gym
        $id = $this->postJson('/api/slots', $this->payload(['repeat_weeks' => 1]))->assertCreated()->assertJsonCount(2, 'data')->json('data.0.slot_id');
        $this->makeSlot(['gym_id' => $this->gym->gym_id]); // a normal session is not a class
        $this->assertTrue(UserNotification::where('user_id', $this->coach->id)->where('title', 'You teach a class')->exists());

        Sanctum::actingAs($this->makeAthleteUser());
        $this->getJson('/api/classes')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Morning Yoga')->assertJsonPath('data.0.level', 'all')
            ->assertJsonPath('data.0.coach_name', $this->coach->name)->assertJsonPath('data.0.booked', false);
        $this->getJson('/api/classes?from='.now(config('fitsync.timezone'))->addDays(7)->toDateString())->assertJsonCount(1, 'data');
        $this->postJson('/api/bookings', ['slot_id' => $id, 'payment_method' => 'cash'])->assertCreated()->assertJsonPath('data.class_title', 'Morning Yoga');
        $this->getJson('/api/classes')->assertJsonPath('data.0.booked', true)->assertJsonPath('data.0.seats_left', 9);

        $this->gym->update(['is_active' => false]);
        $this->getJson('/api/classes')->assertJsonCount(0, 'data');
    }

    public function test_coach_cannot_be_in_two_places(): void
    {
        Sanctum::actingAs($this->coach);
        $own = ['gym_id' => null, 'title' => null, 'class_type' => null, 'coach_trainer_id' => null, 'capacity' => 1];
        $this->postJson('/api/slots', $this->payload($own))->assertCreated();

        Sanctum::actingAs($this->owner);
        $this->postJson('/api/slots', $this->payload())->assertStatus(422)->assertJsonValidationErrors('start_time');
        $id = $this->postJson('/api/slots', $this->payload(['coach_trainer_id' => null]))->assertCreated()->json('data.0.slot_id');
        $this->putJson("/api/slots/{$id}", ['title' => 'Yoga', 'class_type' => 'yoga', 'coach_trainer_id' => $this->coach->trainer->trainer_id])->assertStatus(422);

        // Editing only the price keeps the class details; an empty title turns it into a normal session.
        $this->putJson("/api/slots/{$id}", ['price' => 5])->assertOk()->assertJsonPath('data.title', 'Morning Yoga')->assertJsonPath('data.room', 'Studio');
        $this->putJson("/api/slots/{$id}", ['title' => null])->assertOk()->assertJsonPath('data.title', null)->assertJsonPath('data.room', null);
    }

    public function test_everybody_in_an_online_class_gets_the_same_room(): void
    {
        $slot = $this->makeSlot(['trainer_id' => $this->coach->trainer->trainer_id], ['session_mode' => 'online', 'capacity' => 5]);
        $ids = [];
        $athletes = [$this->makeAthleteUser(), $this->makeAthleteUser(), $this->makeAthleteUser()];
        foreach ($athletes as $i => $a) {
            Sanctum::actingAs($a);
            $ids[$i] = $this->postJson('/api/bookings', ['slot_id' => $slot->slot_id, 'payment_method' => 'card', 'card' => $this->card()])->json('data.booking_id');
        }
        $this->travelTo($slot->start_time);
        Sanctum::actingAs($athletes[0]);
        $link = $this->postJson("/api/bookings/{$ids[0]}/join")->assertOk()->json('meeting_link');
        Sanctum::actingAs($this->coach);
        $this->postJson("/api/bookings/{$ids[1]}/join")->assertOk()->assertJsonPath('meeting_link', $link);
        Sanctum::actingAs($athletes[2]);
        $this->postJson("/api/bookings/{$ids[2]}/join")->assertOk()->assertJsonPath('meeting_link', $link);
        $this->assertSame(1, UserNotification::where('user_id', $athletes[2]->id)->where('title', 'Session started')->count());
        $this->assertSame(0, UserNotification::where('user_id', $athletes[0]->id)->where('title', 'Session started')->count());
    }
}
