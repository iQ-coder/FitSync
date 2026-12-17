<?php

namespace Tests\Feature;

use App\Models\AvailabilitySlot;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BookingTest extends TestCase
{
    use RefreshDatabase;

    private function trainerSlot(array $overrides = []): array
    {
        $trainer = $this->makeTrainer();
        $slot = $this->makeSlot(['trainer_id' => $trainer->trainer->trainer_id], $overrides);

        return [$trainer, $slot];
    }

    public function test_card_booking_is_confirmed_paid_and_invoiced(): void
    {
        [$trainer, $slot] = $this->trainerSlot();
        $athlete = $this->makeAthleteUser();
        Sanctum::actingAs($athlete);

        $response = $this->postJson('/api/bookings', [
            'slot_id' => $slot->slot_id,
            'payment_method' => 'card',
            'card' => $this->card(),
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.status', 'confirmed')
            ->assertJsonPath('data.payment.status', 'paid')
            ->assertJsonPath('data.payment.method', 'card');

        $this->assertNotNull($response->json('data.payment.invoice_number'));
        $this->assertSame(1, $slot->fresh()->booked_count);

        $payment = Payment::first();
        $this->assertSame('4242', $payment->card_last4);
        $this->assertSame(50000.0, (float) $payment->amount);

        // Athlete is linked to the trainer, both sides are notified.
        $this->assertTrue($athlete->athlete->trainers()->where('trainers.trainer_id', $trainer->trainer->trainer_id)->exists());
        $this->assertTrue(UserNotification::where('user_id', $trainer->id)->exists());
    }

    public function test_declined_card_books_nothing(): void
    {
        [, $slot] = $this->trainerSlot();
        Sanctum::actingAs($this->makeAthleteUser());

        $this->postJson('/api/bookings', [
            'slot_id' => $slot->slot_id,
            'payment_method' => 'card',
            'card' => $this->card('4000000000000002'),
        ])->assertStatus(402);

        $this->assertSame(0, Booking::count());
        $this->assertSame(0, $slot->fresh()->booked_count);
    }

    public function test_invalid_card_number_fails_payment(): void
    {
        [, $slot] = $this->trainerSlot();
        Sanctum::actingAs($this->makeAthleteUser());

        $this->postJson('/api/bookings', [
            'slot_id' => $slot->slot_id,
            'payment_method' => 'card',
            'card' => $this->card('4242424242424241'),
        ])->assertStatus(402);

        $this->assertSame(0, Booking::count());
    }

    public function test_full_slot_returns_alternatives(): void
    {
        [$trainer, $slot] = $this->trainerSlot();
        $this->makeSlot(['trainer_id' => $trainer->trainer->trainer_id], [
            'start_time' => now()->addDays(2)->startOfHour(),
            'end_time' => now()->addDays(2)->startOfHour()->addHour(),
        ]);

        Sanctum::actingAs($this->makeAthleteUser());
        $this->postJson('/api/bookings', ['slot_id' => $slot->slot_id, 'payment_method' => 'card', 'card' => $this->card()])
            ->assertCreated();

        Sanctum::actingAs($this->makeAthleteUser());
        $this->postJson('/api/bookings', ['slot_id' => $slot->slot_id, 'payment_method' => 'card', 'card' => $this->card()])
            ->assertStatus(409)
            ->assertJsonCount(1, 'alternatives');

        $this->assertSame(1, $slot->fresh()->booked_count);
    }

    public function test_duplicate_and_past_and_unverified_bookings_are_refused(): void
    {
        [, $slot] = $this->trainerSlot(['capacity' => 3]);
        Sanctum::actingAs($this->makeAthleteUser());

        $this->postJson('/api/bookings', ['slot_id' => $slot->slot_id, 'payment_method' => 'cash'])->assertCreated();
        $this->postJson('/api/bookings', ['slot_id' => $slot->slot_id, 'payment_method' => 'cash'])->assertStatus(409);

        [, $past] = $this->trainerSlot(['start_time' => now()->subHour(), 'end_time' => now()->addHour()]);
        $this->postJson('/api/bookings', ['slot_id' => $past->slot_id, 'payment_method' => 'cash'])->assertStatus(410);

        $unverified = $this->makeTrainer(false);
        $hidden = $this->makeSlot(['trainer_id' => $unverified->trainer->trainer_id]);
        $this->postJson('/api/bookings', ['slot_id' => $hidden->slot_id, 'payment_method' => 'cash'])->assertStatus(410);
    }

    public function test_two_sessions_at_the_same_time_are_refused(): void
    {
        $at = fn (int $h, int $m = 0) => now()->addDays(2)->setTime($h, $m);
        [$trainer, $first] = $this->trainerSlot(['start_time' => $at(10), 'end_time' => $at(11)]);
        [, $overlap] = $this->trainerSlot(['start_time' => $at(10, 30), 'end_time' => $at(11, 30)]);
        [, $after] = $this->trainerSlot(['start_time' => $at(11), 'end_time' => $at(12)]);

        Sanctum::actingAs($this->makeAthleteUser());
        $id = $this->postJson('/api/bookings', ['slot_id' => $first->slot_id, 'payment_method' => 'cash'])->assertCreated()->json('data.booking_id');
        $this->postJson('/api/bookings', ['slot_id' => $overlap->slot_id, 'payment_method' => 'card', 'card' => $this->card()])
            ->assertStatus(409)->assertJsonPath('clash.provider_name', $trainer->name);
        $this->assertSame(1, Payment::count()); // the card was not charged
        $this->postJson('/api/bookings', ['slot_id' => $after->slot_id, 'payment_method' => 'cash'])->assertCreated(); // back to back

        $this->postJson("/api/bookings/{$id}/cancel")->assertOk();
        $this->postJson("/api/bookings/{$id}/cancel")->assertStatus(409);
        $this->postJson('/api/bookings', ['slot_id' => $overlap->slot_id, 'payment_method' => 'cash'])->assertStatus(409); // still clashes with the 11:00 one
    }

    public function test_cash_booking_waits_for_provider_then_is_paid(): void
    {
        [$trainer, $slot] = $this->trainerSlot();
        $athlete = $this->makeAthleteUser();

        Sanctum::actingAs($athlete);
        $id = $this->postJson('/api/bookings', ['slot_id' => $slot->slot_id, 'payment_method' => 'cash'])
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.payment.status', 'pending')
            ->json('data.booking_id');

        // Seat is held while pending.
        $this->assertSame(1, $slot->fresh()->booked_count);

        // Athletes cannot accept their own booking.
        $this->postJson("/api/bookings/{$id}/accept")->assertForbidden();

        Sanctum::actingAs($trainer);
        $this->postJson("/api/bookings/{$id}/mark-paid")->assertStatus(409);
        $this->postJson("/api/bookings/{$id}/accept")->assertOk()->assertJsonPath('data.status', 'confirmed');
        $this->postJson("/api/bookings/{$id}/mark-paid")->assertOk()->assertJsonPath('data.payment.status', 'paid');

        $this->assertNotNull(Payment::first()->invoice);
    }

    public function test_other_provider_cannot_touch_booking(): void
    {
        [, $slot] = $this->trainerSlot();
        Sanctum::actingAs($this->makeAthleteUser());
        $id = $this->postJson('/api/bookings', ['slot_id' => $slot->slot_id, 'payment_method' => 'cash'])->json('data.booking_id');

        Sanctum::actingAs($this->makeTrainer());
        $this->postJson("/api/bookings/{$id}/accept")->assertNotFound();
        $this->getJson("/api/bookings/{$id}")->assertNotFound();

        Sanctum::actingAs($this->makeAthleteUser());
        $this->postJson("/api/bookings/{$id}/cancel")->assertNotFound();
    }

    public function test_reject_releases_the_seat(): void
    {
        [$trainer, $slot] = $this->trainerSlot();
        Sanctum::actingAs($this->makeAthleteUser());
        $id = $this->postJson('/api/bookings', ['slot_id' => $slot->slot_id, 'payment_method' => 'cash'])->json('data.booking_id');

        Sanctum::actingAs($trainer);
        $this->postJson("/api/bookings/{$id}/reject", ['reason' => 'Fully booked'])
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected')
            ->assertJsonPath('data.payment.status', 'cancelled');

        $this->assertSame(0, $slot->fresh()->booked_count);
    }

    public function test_cancel_refunds_card_payment(): void
    {
        [, $slot] = $this->trainerSlot();
        Sanctum::actingAs($this->makeAthleteUser());
        $id = $this->postJson('/api/bookings', ['slot_id' => $slot->slot_id, 'payment_method' => 'card', 'card' => $this->card()])
            ->json('data.booking_id');

        $this->postJson("/api/bookings/{$id}/cancel", ['reason' => 'Sick'])
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.payment.status', 'refunded');

        $this->assertSame(0, $slot->fresh()->booked_count);
        $this->postJson("/api/bookings/{$id}/cancel")->assertStatus(409);
    }

    public function test_deleting_slot_cancels_its_bookings(): void
    {
        [$trainer, $slot] = $this->trainerSlot();
        Sanctum::actingAs($this->makeAthleteUser());
        $id = $this->postJson('/api/bookings', ['slot_id' => $slot->slot_id, 'payment_method' => 'card', 'card' => $this->card()])
            ->json('data.booking_id');

        Sanctum::actingAs($trainer);
        $this->deleteJson("/api/slots/{$slot->slot_id}")->assertOk();

        $booking = Booking::find($id);
        $this->assertSame('cancelled', $booking->status);
        $this->assertSame('refunded', $booking->payment->status);
    }

    public function test_slots_require_certification_and_no_overlap(): void
    {
        Sanctum::actingAs($this->makeTrainer(false));
        $payload = [
            'start_time' => now()->addDays(3)->setTime(10, 0)->toIso8601String(),
            'end_time' => now()->addDays(3)->setTime(11, 0)->toIso8601String(),
            'session_mode' => 'online',
            'capacity' => 1,
        ];
        $this->postJson('/api/slots', $payload)->assertForbidden();

        Sanctum::actingAs($this->makeTrainer());
        $this->postJson('/api/slots', $payload + ['repeat_weeks' => 2])->assertCreated();
        $this->assertSame(3, AvailabilitySlot::count());
        $this->postJson('/api/slots', $payload)->assertStatus(422);
    }

    public function test_video_session_join_rules(): void
    {
        [$trainer, $slot] = $this->trainerSlot(['session_mode' => 'online']);
        $athlete = $this->makeAthleteUser();
        Sanctum::actingAs($athlete);
        $id = $this->postJson('/api/bookings', ['slot_id' => $slot->slot_id, 'payment_method' => 'card', 'card' => $this->card()])
            ->json('data.booking_id');

        // Too early.
        $this->postJson("/api/bookings/{$id}/join")->assertStatus(423)->assertJsonStructure(['opens_at']);

        // Non participants cannot see the room.
        Sanctum::actingAs($this->makeAthleteUser());
        $this->postJson("/api/bookings/{$id}/join")->assertNotFound();

        // 5 minutes before the start the room opens.
        $this->travelTo($slot->start_time->copy()->subMinutes(5));
        Sanctum::actingAs($athlete);
        $link = $this->postJson("/api/bookings/{$id}/join")
            ->assertOk()
            ->assertJsonPath('session_status', 'in_progress')
            ->json('meeting_link');

        $this->assertStringStartsWith('https://meet.jit.si/FitSync-'.$id.'-', $link);

        // The trainer gets the same room.
        Sanctum::actingAs($trainer);
        $this->postJson("/api/bookings/{$id}/join")->assertOk()->assertJsonPath('meeting_link', $link);

        // Chat fallback.
        $this->postJson("/api/bookings/{$id}/fallback-chat")->assertOk()->assertJsonPath('chat_user_id', $athlete->id);

        // After the end.
        $this->travelTo($slot->end_time->copy()->addMinute());
        $this->postJson("/api/bookings/{$id}/join")->assertStatus(410);
    }

    public function test_review_after_session_only_once(): void
    {
        [$trainer, $slot] = $this->trainerSlot();
        $athlete = $this->makeAthleteUser();
        Sanctum::actingAs($athlete);
        $id = $this->postJson('/api/bookings', ['slot_id' => $slot->slot_id, 'payment_method' => 'card', 'card' => $this->card()])
            ->json('data.booking_id');

        $this->postJson('/api/reviews', ['booking_id' => $id, 'rating' => 5])->assertStatus(409);

        $this->travelTo($slot->end_time->copy()->addHour());
        $this->postJson('/api/reviews', ['booking_id' => $id, 'rating' => 5, 'comment' => 'Great'])->assertCreated();
        $this->postJson('/api/reviews', ['booking_id' => $id, 'rating' => 4])->assertStatus(409);

        $this->getJson('/api/trainers/'.$trainer->trainer->trainer_id)
            ->assertOk()
            ->assertJsonPath('data.rating', 5);
    }

    public function test_payments_list_and_invoice(): void
    {
        [, $slot] = $this->trainerSlot();
        $athlete = $this->makeAthleteUser();
        Sanctum::actingAs($athlete);
        $this->postJson('/api/bookings', ['slot_id' => $slot->slot_id, 'payment_method' => 'card', 'card' => $this->card()]);

        $paymentId = $this->getJson('/api/payments')->assertOk()->assertJsonCount(1, 'data')->json('data.0.payment_id');
        $this->getJson("/api/payments/{$paymentId}/invoice")->assertOk();

        Sanctum::actingAs($this->makeAthleteUser());
        $this->getJson("/api/payments/{$paymentId}/invoice")->assertNotFound();
    }
}
