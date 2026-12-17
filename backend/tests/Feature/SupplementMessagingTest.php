<?php

namespace Tests\Feature;

use App\Models\Distributor;
use App\Models\Supplement;
use App\Models\SupplementScan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SupplementMessagingTest extends TestCase
{
    use RefreshDatabase;

    public function test_supplement_qr_results(): void
    {
        $good = Distributor::create(['name' => 'Good', 'approval_status' => 'approved']);
        $bad = Distributor::create(['name' => 'Unknown', 'approval_status' => 'pending']);

        Supplement::create(['distributor_id' => $good->distributor_id, 'name' => 'Whey', 'qr_code' => 'FS-SUP-AAAAAAAAAAAAAAAA', 'expiry_date' => now()->addYear()->toDateString()]);
        Supplement::create(['distributor_id' => $good->distributor_id, 'name' => 'Old', 'qr_code' => 'FS-SUP-BBBBBBBBBBBBBBBB', 'expiry_date' => now()->subDays(3)->toDateString()]);
        Supplement::create(['distributor_id' => $bad->distributor_id, 'name' => 'Grey', 'qr_code' => 'FS-SUP-CCCCCCCCCCCCCCCC', 'expiry_date' => now()->addYear()->toDateString()]);

        Sanctum::actingAs($this->makeAthleteUser());

        $this->postJson('/api/supplements/verify', ['code' => 'FS-SUP-AAAAAAAAAAAAAAAA'])->assertOk()->assertJsonPath('result', 'registered');
        $this->postJson('/api/supplements/verify', ['code' => 'FS-SUP-BBBBBBBBBBBBBBBB'])->assertOk()->assertJsonPath('result', 'expired');
        $this->postJson('/api/supplements/verify', ['code' => 'FS-SUP-CCCCCCCCCCCCCCCC'])->assertOk()->assertJsonPath('result', 'unverified_distributor');
        $this->postJson('/api/supplements/verify', ['code' => 'FS-SUP-ZZZZZZZZZZZZZZZZ'])->assertOk()->assertJsonPath('result', 'unknown');
        $this->postJson('/api/supplements/verify', ['code' => 'hello'])->assertOk()->assertJsonPath('result', 'unknown');

        $this->assertSame(5, SupplementScan::count());
        $this->getJson('/api/supplements/scans')->assertOk()->assertJsonCount(5, 'data');
    }

    public function test_admin_supplements_get_unique_codes(): void
    {
        Sanctum::actingAs($this->makeUser('admin'));
        $distributorId = $this->postJson('/api/admin/distributors', ['name' => 'Pharma'])->assertCreated()->json('data.distributor_id');

        $codes = collect(range(1, 3))->map(fn () => $this->postJson('/api/admin/supplements', [
            'distributor_id' => $distributorId,
            'name' => 'Creatine',
            'expiry_date' => now()->addYear()->toDateString(),
        ])->assertCreated()->json('data.qr_code'));

        $this->assertSame(3, $codes->unique()->count());
        $codes->each(fn ($c) => $this->assertMatchesRegularExpression('/^FS-SUP-[A-Z0-9]{16}$/', $c));

        Sanctum::actingAs($this->makeAthleteUser());
        $this->postJson('/api/admin/supplements', [])->assertForbidden();
    }

    public function test_messaging_permissions(): void
    {
        $athlete = $this->makeAthleteUser();
        $other = $this->makeAthleteUser();
        $trainer = $this->makeTrainer();

        // Athletes cannot message each other.
        Sanctum::actingAs($athlete);
        $this->postJson('/api/messages', ['receiver_id' => $other->id, 'content' => 'hi'])->assertForbidden();

        // A trainer cannot cold-message an unrelated athlete.
        Sanctum::actingAs($trainer);
        $this->postJson('/api/messages', ['receiver_id' => $athlete->id, 'content' => 'Buy my plan'])->assertForbidden();

        // The athlete writes first, then the trainer can reply.
        Sanctum::actingAs($athlete);
        $this->postJson('/api/messages', ['receiver_id' => $trainer->id, 'content' => 'Hello coach'])->assertCreated();

        Sanctum::actingAs($trainer);
        $this->postJson('/api/messages', ['receiver_id' => $athlete->id, 'content' => 'Hi!'])->assertCreated();
        $this->getJson('/api/conversations')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson("/api/messages/{$athlete->id}")->assertOk()->assertJsonCount(2, 'data');

        // Nobody can read a thread they are not in.
        Sanctum::actingAs($other);
        $this->getJson("/api/messages/{$trainer->id}")->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_dashboard_for_every_role(): void
    {
        foreach (['athlete', 'trainer', 'nutritionist', 'gym_owner', 'admin'] as $role) {
            Sanctum::actingAs($this->makeUser($role));
            $this->getJson('/api/dashboard')->assertOk();
        }
    }

    public function test_notifications_read_flow(): void
    {
        $user = $this->makeAthleteUser();
        \App\Services\Notifier::send($user->id, 'Hello', 'World', 'system', '/');
        Sanctum::actingAs($user);

        $res = $this->getJson('/api/notifications')->assertOk();
        $id = $res->json('data.0.notification_id');
        $this->assertSame(1, $res->json('unread_count'));

        $this->postJson("/api/notifications/{$id}/read")->assertOk();
        $this->assertSame(0, $this->getJson('/api/notifications')->json('unread_count'));

        Sanctum::actingAs($this->makeAthleteUser());
        $this->postJson("/api/notifications/{$id}/read")->assertNotFound();
    }
}
