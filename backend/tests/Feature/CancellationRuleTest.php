<?php

namespace Tests\Feature;

use App\Models\AvailabilitySlot;
use App\Models\Booking;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CancellationRuleTest extends TestCase
{
    use RefreshDatabase;

    private User $trainer;

    private User $athlete;

    private AvailabilitySlot $slot;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();
        $this->trainer = $this->makeTrainer();
        $this->athlete = $this->makeAthleteUser();
        $this->slot = $this->makeSlot(['trainer_id' => $this->trainer->trainer->trainer_id], [
            'price' => 1001, 'start_time' => now()->addHours(30), 'end_time' => now()->addHours(31),
        ]);
    }

    private function book(string $method = 'card'): int
    {
        Sanctum::actingAs($this->athlete);

        return $this->postJson('/api/bookings', ['slot_id' => $this->slot->slot_id, 'payment_method' => $method, 'card' => $this->card()])
            ->assertCreated()->json('data.booking_id');
    }

    private function message(User $user): string
    {
        return UserNotification::where('user_id', $user->id)->where('title', 'Booking cancelled')->latest('notification_id')->value('message');
    }

    public function test_free_until_twelve_hours_before(): void
    {
        $id = $this->book();
        $this->travel(18)->hours(); // exactly 12 hours left

        $this->getJson("/api/bookings/{$id}")->assertJsonPath('data.cancellation.refund_now', 1001);
        $this->postJson("/api/bookings/{$id}/cancel", ['expected_refund' => 1001])->assertOk()
            ->assertJsonPath('data.payment.status', 'refunded')
            ->assertJsonPath('data.payment.refunded_amount', 1001)
            ->assertJsonPath('data.cancellation', null);
        $this->assertStringNotContainsString('late', $this->message($this->trainer));
    }

    public function test_late_cancellation_gives_half_back_and_the_rest_counts_as_revenue(): void
    {
        $id = $this->book();
        $this->travel(18 * 60 + 1)->minutes();

        // The screen still showed a full refund: ask again instead of taking the money.
        $this->postJson("/api/bookings/{$id}/cancel", ['expected_refund' => 1001])->assertStatus(409);
        $this->assertSame('confirmed', Booking::find($id)->status);

        $this->getJson("/api/bookings/{$id}")->assertJsonPath('data.cancellation.refund_now', 500.5);
        $this->postJson("/api/bookings/{$id}/cancel", ['expected_refund' => 500.5])->assertOk()
            ->assertJsonPath('data.payment.status', 'partially_refunded')
            ->assertJsonPath('data.payment.refunded_amount', 500.5);
        $this->assertSame(0, $this->slot->fresh()->booked_count);
        $this->assertStringContainsString('late cancellation, so you keep 501 SYP', $this->message($this->trainer));

        $payment = $this->getJson('/api/payments')->assertOk()->assertJsonPath('total_paid', 500.5)->json('data.0');
        $this->getJson("/api/payments/{$payment['payment_id']}/invoice")->assertOk()->assertJsonPath('data.refunded_amount', 500.5);

        Sanctum::actingAs($this->trainer);
        $this->getJson('/api/dashboard')->assertOk()->assertJsonFragment(['earnings_this_month' => 500.5]);
    }

    public function test_provider_cancelling_late_refunds_everything(): void
    {
        $id = $this->book();
        $this->travel(29)->hours();

        Sanctum::actingAs($this->trainer);
        $this->postJson("/api/bookings/{$id}/cancel")->assertOk()->assertJsonPath('data.payment.status', 'refunded');
        $this->assertStringContainsString('You get the full 1,001 SYP back', $this->message($this->athlete));
    }

    public function test_moved_session_can_always_be_cancelled_for_free(): void
    {
        $id = $this->book();
        Sanctum::actingAs($this->trainer);
        $this->putJson("/api/slots/{$this->slot->slot_id}", [
            'start_time' => now()->addHours(3)->toIso8601String(), 'end_time' => now()->addHours(4)->toIso8601String(),
        ])->assertOk();

        Sanctum::actingAs($this->athlete);
        $this->getJson("/api/bookings/{$id}")->assertJsonPath('data.cancellation.moved', true)->assertJsonPath('data.cancellation.refund_now', 1001);
        $this->postJson("/api/bookings/{$id}/cancel")->assertOk()->assertJsonPath('data.payment.status', 'refunded');
    }

    public function test_pay_on_arrival_has_nothing_to_refund(): void
    {
        $id = $this->book('cash');
        $this->travel(29)->hours();

        $this->getJson("/api/bookings/{$id}")->assertJsonPath('data.cancellation', null);
        $this->postJson("/api/bookings/{$id}/cancel")->assertOk()
            ->assertJsonPath('data.payment.status', 'cancelled')
            ->assertJsonPath('data.payment.refunded_amount', 0);
    }
}
