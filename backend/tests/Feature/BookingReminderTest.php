<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BookingReminderTest extends TestCase
{
    use RefreshDatabase;

    private User $trainer;

    private User $athlete;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->startOfHour());
        $this->trainer = $this->makeTrainer();
        $this->athlete = $this->makeAthleteUser();
    }

    private function book(int $hoursAhead, string $method = 'card', array $slot = []): Booking
    {
        $start = now()->addHours($hoursAhead);
        $slot = $this->makeSlot(['trainer_id' => $this->trainer->trainer->trainer_id], $slot + ['start_time' => $start, 'end_time' => $start->copy()->addHour()]);
        Sanctum::actingAs($this->athlete);

        return Booking::find($this->postJson('/api/bookings', ['slot_id' => $slot->slot_id, 'payment_method' => $method, 'card' => $this->card()])->assertCreated()->json('data.booking_id'));
    }

    private function sent(): array
    {
        $this->artisan('reminders:send')->assertSuccessful();

        return UserNotification::where('user_id', $this->athlete->id)->whereIn('title', ['Upcoming session', 'Your session starts soon'])->orderBy('notification_id')->pluck('title')->all();
    }

    public function test_reminders_the_day_before_and_one_hour_before_only_once(): void
    {
        $this->book(48);
        $this->assertSame([], $this->sent());
        $this->travel(24)->hours();
        $this->assertSame(['Upcoming session'], $this->sent());
        $this->travel(5)->minutes();
        $this->assertCount(1, $this->sent());
        $this->travel(22 * 60 + 56)->minutes();
        $this->assertSame(['Upcoming session', 'Your session starts soon'], $this->sent());
        $this->travel(5)->minutes();
        $this->assertCount(2, $this->sent());
    }

    public function test_late_bookings_and_unconfirmed_ones(): void
    {
        $this->book(10); // booked today: only the one-hour reminder
        $this->book(30, 'cash'); // not accepted yet
        $this->assertSame([], $this->sent());
        $this->travel(9)->hours();
        $this->assertSame(['Your session starts soon'], $this->sent());
        $this->travel(20)->hours();
        $this->assertCount(1, $this->sent());
    }

    public function test_a_moved_session_is_reminded_again(): void
    {
        $booking = $this->book(48);
        $this->travel(25)->hours();
        $this->assertCount(1, $this->sent());

        Sanctum::actingAs($this->trainer);
        $start = now()->addHours(72);
        $this->putJson("/api/slots/{$booking->slot_id}", ['start_time' => $start->toIso8601String(), 'end_time' => $start->copy()->addHour()->toIso8601String()])->assertOk();
        $this->travel(49)->hours();
        $this->assertCount(2, $this->sent());
    }

    public function test_calendar_file_needs_its_signed_link(): void
    {
        $booking = $this->book(48, 'card', ['title' => 'يوغا الصباح, المستوى الأول للمبتدئين في النادي', 'class_type' => 'yoga', 'room' => 'Studio; 1', 'what_to_bring' => 'Mat, water']);
        $url = $this->getJson("/api/bookings/{$booking->booking_id}")->json('data.calendar_url');
        $this->app['auth']->forgetGuards();

        $this->get("/api/bookings/{$booking->booking_id}/calendar")->assertForbidden();
        $this->get(str_replace("bookings/{$booking->booking_id}/", 'bookings/'.($booking->booking_id + 1).'/', $url))->assertForbidden();
        $body = $this->get($url)->assertOk()->assertHeader('Content-Type', 'text/calendar; charset=utf-8')->getContent();

        $this->assertStringContainsString('DTSTART:'.$booking->scheduled_at->utc()->format('Ymd\THis\Z')."\r\n", $body);
        $this->assertStringContainsString('LOCATION:Studio\; 1', $body);
        foreach (explode("\r\n", $body) as $line) {
            $this->assertLessThanOrEqual(75, strlen($line));
            $this->assertTrue(mb_check_encoding($line, 'UTF-8'));
        }
        $this->assertStringContainsString('يوغا الصباح\, المستوى الأول للمبتدئين في النادي', str_replace("\r\n ", '', $body));

        Sanctum::actingAs($this->athlete);
        $this->postJson("/api/bookings/{$booking->booking_id}/cancel")->assertOk()->assertJsonPath('data.calendar_url', null);
        $this->get($url)->assertNotFound();
    }
}
