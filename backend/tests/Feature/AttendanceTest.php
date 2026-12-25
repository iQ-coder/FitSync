<?php

namespace Tests\Feature;

use App\Models\AvailabilitySlot;
use App\Models\Booking;
use App\Models\Gym;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\CheckInCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AttendanceTest extends TestCase
{
    use RefreshDatabase;

    private User $trainer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->trainer = $this->makeTrainer();
    }

    /** A session that starts in 23-24 hours. */
    private function slot(array $owner = [], array $more = []): AvailabilitySlot
    {
        return $this->makeSlot($owner ?: ['trainer_id' => $this->trainer->trainer->trainer_id], ['capacity' => 5, 'price' => 1000] + $more);
    }

    private function book(User $athlete, AvailabilitySlot $slot, string $method = 'card'): int
    {
        Sanctum::actingAs($athlete);

        return $this->postJson('/api/bookings', ['slot_id' => $slot->slot_id, 'payment_method' => $method, 'card' => $this->card()])
            ->assertCreated()->json('data.booking_id');
    }

    private function mark(int $id, bool $came): \Illuminate\Testing\TestResponse
    {
        return $this->putJson("/api/bookings/{$id}/attendance", ['came' => $came]);
    }

    private function told(User $user, string $title): int
    {
        return UserNotification::where('user_id', $user->id)->where('title', $title)->count();
    }

    private function gym(User $owner): Gym
    {
        return Gym::create(['gym_owner_id' => $owner->gymOwner->gym_owner_id, 'name' => 'Iron', 'location' => 'Damascus', 'is_active' => true, 'session_price' => 1000]);
    }

    public function test_mark_correct_and_count(): void
    {
        [$a, $b] = [$this->makeAthleteUser(), $this->makeAthleteUser()];
        $slot = $this->slot();
        [$first, $second] = [$this->book($a, $slot), $this->book($b, $slot)];

        Sanctum::actingAs($this->trainer);
        $this->mark($first, true)->assertStatus(409); // not started
        $this->travelTo($slot->end_time->addMinute());
        $this->getJson('/api/dashboard')->assertJsonFragment(['attendance_to_mark' => 2]);

        $this->mark($first, false)->assertOk();
        $this->assertSame(1, $this->told($a, 'Session marked as missed'));
        $this->postJson("/api/slots/{$slot->slot_id}/attendance/all")->assertOk(); // only the rest
        $list = $this->getJson('/api/session-attendance')->assertOk()->assertJsonPath('sessions.0.to_mark', 0);
        $this->assertSame([[0, 1], [1, 0]], array_map(fn ($p) => [$p['came'], $p['missed']], $list->json('people')));
        $this->assertSame('completed', Booking::find($second)->status);
        $this->assertSame(1, $this->told($b, 'How was your session?'));
        $this->assertSame(0, $this->told($a, 'How was your session?'));

        Sanctum::actingAs($a);
        $this->getJson("/api/bookings/{$first}")->assertJsonPath('data.attendance', 'missed')->assertJsonPath('data.can_review', false);
        $this->postJson('/api/reviews', ['booking_id' => $first, 'rating' => 1])->assertStatus(409);

        Sanctum::actingAs($this->trainer);
        $this->mark($first, true)->assertOk();
        $this->mark($first, true)->assertOk(); // a second tap changes nothing
        $this->assertSame(1, $this->told($a, 'Attendance corrected'));
        $this->getJson('/api/bookings')->assertJsonPath('data.0.history', ['came' => 1, 'missed' => 0]);

        $this->travel(15)->days();
        $this->mark($first, false)->assertStatus(409);
    }

    public function test_marking_during_a_video_session_keeps_it_open(): void
    {
        $athlete = $this->makeAthleteUser();
        $slot = $this->slot([], ['session_mode' => 'online']);
        $id = $this->book($athlete, $slot);
        $this->travelTo($slot->start_time->addMinutes(5));

        Sanctum::actingAs($this->trainer);
        $this->mark($id, true)->assertOk();
        $this->postJson("/api/bookings/{$id}/join")->assertOk();
        $this->assertSame(0, $this->told($athlete, 'How was your session?'));

        $this->travelTo($slot->end_time->addMinute());
        $this->artisan('reminders:send');
        $this->artisan('reminders:send');
        $this->assertSame('completed', Booking::find($id)->status);
        $this->assertSame(1, $this->told($athlete, 'How was your session?'));
    }

    public function test_cash_is_not_owed_for_a_missed_session(): void
    {
        $slot = $this->slot();
        $id = $this->book($this->makeAthleteUser(), $slot, 'cash');
        Sanctum::actingAs($this->trainer);
        $this->postJson("/api/bookings/{$id}/accept")->assertOk();
        $this->travelTo($slot->end_time->addMinute());

        $this->mark($id, false)->assertOk();
        $this->assertSame('cancelled', Booking::find($id)->payment->status);
        $this->mark($id, true)->assertOk();
        $this->assertSame('pending', Booking::find($id)->payment->status);
        $this->postJson("/api/bookings/{$id}/mark-paid")->assertOk();
    }

    public function test_only_the_provider_can_mark(): void
    {
        $athlete = $this->makeAthleteUser();
        $slot = $this->slot();
        $id = $this->book($athlete, $slot);
        $this->travelTo($slot->end_time->addMinute());

        $this->mark($id, true)->assertForbidden(); // the athlete
        Sanctum::actingAs($this->makeTrainer());
        $this->mark($id, true)->assertNotFound();
        $this->postJson("/api/slots/{$slot->slot_id}/attendance/all")->assertNotFound();
        $this->getJson('/api/session-attendance')->assertJsonCount(0, 'sessions')->assertJsonCount(0, 'people');
    }

    public function test_coach_of_a_gym_class_can_mark_it(): void
    {
        $owner = $this->makeUser('gym_owner');
        $gym = $this->gym($owner);
        $slot = $this->slot(['gym_id' => $gym->gym_id], ['title' => 'Yoga', 'class_type' => 'yoga', 'level' => 'all', 'coach_trainer_id' => $this->trainer->trainer->trainer_id]);
        $id = $this->book($this->makeAthleteUser(), $slot);
        $this->travelTo($slot->end_time->addMinute());

        Sanctum::actingAs($this->trainer);
        $this->getJson('/api/session-attendance')->assertJsonPath('sessions.0.title', 'Yoga');
        $this->mark($id, false)->assertOk();
        Sanctum::actingAs($owner);
        $this->getJson('/api/session-attendance')->assertJsonPath('people.0.missed', 1);
    }

    public function test_gym_check_in_marks_the_booked_session(): void
    {
        $owner = $this->makeUser('gym_owner');
        $gym = $this->gym($owner);
        $athlete = $this->makeAthleteUser();
        $slot = $this->slot(['gym_id' => $gym->gym_id]);
        $id = $this->book($athlete, $slot);
        $this->travelTo($slot->start_time->subMinutes(20));

        Sanctum::actingAs($athlete);
        $code = $this->getJson('/api/check-in-code')->assertOk()->json('code');
        Sanctum::actingAs($owner);
        $this->postJson("/api/owner/gyms/{$gym->gym_id}/check-in", ['code' => $code])->assertOk();
        $this->assertSame('attended', Booking::find($id)->attendance);
        $this->assertNotNull(Booking::find($id)->checked_in_at);
    }

    private function codeOf(User $athlete): string
    {
        Sanctum::actingAs($athlete);

        return $this->getJson('/api/check-in-code')->assertOk()->json('code');
    }

    private function scan(string $code, ?User $trainer = null): \Illuminate\Testing\TestResponse
    {
        Sanctum::actingAs($trainer ?? $this->trainer);

        return $this->postJson('/api/trainer/check-in', ['code' => $code]);
    }

    public function test_trainer_scans_the_qr_code_of_the_athlete(): void
    {
        $athlete = $this->makeAthleteUser();
        $slot = $this->slot();
        $next = $this->slot([], ['start_time' => $slot->end_time, 'end_time' => $slot->end_time->addHour()]);
        [$id, $nextId] = [$this->book($athlete, $slot), $this->book($athlete, $next)];
        $this->getJson("/api/bookings/{$id}")->assertJsonPath('data.can_check_in', true);

        $this->travelTo($slot->start_time->subMinutes(61));
        $this->scan($this->codeOf($athlete))->assertStatus(409); // too early
        $this->travelTo($slot->start_time->subMinutes(5));
        $code = $this->codeOf($athlete);
        $this->scan($code, $this->makeTrainer())->assertStatus(409); // somebody else's session
        $this->scan($code.'0')->assertStatus(422);
        $this->assertNull(Booking::find($id)->attendance);

        $this->scan($code)->assertOk()->assertJsonPath('message', 'Checked in.')->assertJsonPath('athlete.name', $athlete->name);
        $this->scan($code)->assertOk()->assertJsonPath('message', 'Already checked in.');
        $this->assertSame('attended', Booking::find($id)->attendance);
        $this->assertNull(Booking::find($nextId)->attendance); // a second scan does not use up the next session

        $this->travelTo($slot->start_time->addMinute());
        $codes = app(CheckInCode::class);
        $this->scan($codes->make($athlete->athlete->athlete_id, $codes->window() - 2))->assertStatus(422); // an old screenshot
        $this->getJson('/api/session-attendance')->assertJsonPath('sessions.0.people.0.checked_in', true);
        Sanctum::actingAs($athlete);
        $this->getJson("/api/bookings/{$id}")->assertJsonPath('data.can_check_in', false);
        $this->postJson('/api/trainer/check-in', ['code' => $code])->assertForbidden();

        $this->travelTo($next->start_time->addMinutes(5));
        $this->scan($this->codeOf($athlete))->assertOk()->assertJsonPath('message', 'Checked in.');
        $this->assertNotNull(Booking::find($nextId)->checked_in_at);
    }

    public function test_scan_corrects_a_wrong_mark_and_a_hand_mark_is_not_a_scan(): void
    {
        [$a, $b] = [$this->makeAthleteUser(), $this->makeAthleteUser()];
        $slot = $this->slot();
        [$first, $second] = [$this->book($a, $slot), $this->book($b, $slot)];
        $this->travelTo($slot->start_time->addMinutes(10));

        Sanctum::actingAs($this->trainer);
        $this->mark($first, false)->assertOk();
        $this->mark($second, true)->assertOk();
        $this->scan($this->codeOf($a))->assertOk();
        $this->assertSame('attended', Booking::find($first)->attendance);
        $this->assertNull(Booking::find($second)->checked_in_at);
    }

    public function test_online_sessions_have_no_qr_check_in(): void
    {
        $athlete = $this->makeAthleteUser();
        $slot = $this->slot([], ['session_mode' => 'online']);
        $id = $this->book($athlete, $slot);
        $this->getJson("/api/bookings/{$id}")->assertJsonPath('data.can_check_in', false);
        $this->travelTo($slot->start_time->addMinute());
        $this->scan($this->codeOf($athlete))->assertStatus(409);
    }
}
