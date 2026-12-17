<?php

namespace Tests\Feature;

use App\Models\Distributor;
use App\Models\Supplement;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SupplementPackageTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Supplement $whey;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->makeUser('admin');
        $this->whey = Supplement::create(['distributor_id' => Distributor::create(['name' => 'Good', 'approval_status' => 'approved'])->distributor_id,
            'name' => 'Whey', 'qr_code' => 'FS-SUP-AAAAAAAAAAAAAAAA', 'expiry_date' => now()->addYear()->toDateString()]);
    }

    private function code(): string
    {
        Sanctum::actingAs($this->admin);

        return $this->postJson("/api/admin/supplements/{$this->whey->supplement_id}/packages", ['count' => 1])->assertCreated()->json('codes.0');
    }

    private function scan(string $code)
    {
        return $this->postJson('/api/supplements/verify', ['code' => $code])->assertOk();
    }

    public function test_admin_makes_one_code_per_package(): void
    {
        Sanctum::actingAs($this->admin);
        $url = "/api/admin/supplements/{$this->whey->supplement_id}/packages";
        $codes = $this->postJson($url, ['count' => 25])->assertCreated()->json('codes');
        $this->assertCount(25, array_unique($codes));
        $this->assertMatchesRegularExpression('/^FS-TUB-[A-Z0-9]{16}$/', $codes[0]);
        $this->postJson($url, ['count' => 201])->assertStatus(422);
        $this->getJson($url)->assertOk()->assertJsonCount(25, 'data');
        $this->getJson('/api/admin/supplements')->assertJsonPath('data.0.packages_count', 25)->assertJsonPath('data.0.claimed_count', 0);

        Sanctum::actingAs($this->makeAthleteUser());
        $this->postJson($url, ['count' => 1])->assertForbidden();
        $this->getJson($url)->assertForbidden();
    }

    public function test_checking_in_the_shop_uses_nothing_up_but_a_copied_label_is_caught(): void
    {
        $code = $this->code();
        $buyer = $this->makeAthleteUser();
        Sanctum::actingAs($this->makeAthleteUser());
        $this->scan($code)->assertJsonPath('result', 'authentic')->assertJsonPath('package.can_claim', true);

        Sanctum::actingAs($buyer);
        $this->scan(strtolower($code))->assertJsonPath('result', 'authentic')->assertJsonPath('package.other_checks', 1);
        $this->postJson("/api/supplements/packages/{$code}/claim")->assertOk()->assertJsonPath('package.mine', true);
        $this->scan($code)->assertJsonPath('result', 'authentic')->assertJsonPath('package.can_claim', false);

        Sanctum::actingAs($this->makeAthleteUser());
        $res = $this->scan($code)->assertJsonPath('result', 'already_claimed')->assertJsonPath('package.mine', false);
        $this->assertStringNotContainsString($buyer->name, $res->getContent()); // never says who
        $this->scan($code);
        $this->postJson("/api/supplements/packages/{$code}/claim")->assertStatus(409);
        $this->deleteJson("/api/supplements/packages/{$code}/claim")->assertNotFound();
        $this->assertSame(1, UserNotification::where('user_id', $this->admin->id)->where('title', 'Possible copied label')->count());

        Sanctum::actingAs($this->admin);
        $this->getJson('/api/admin/supplements')->assertJsonPath('data.0.copied_count', 1);
        $this->getJson('/api/admin/overview')->assertJsonPath('suspicious_scans_this_month', 2);
    }

    public function test_a_wrong_tap_can_be_undone_for_a_day(): void
    {
        $code = $this->code();
        Sanctum::actingAs($this->makeAthleteUser());
        $this->postJson("/api/supplements/packages/{$code}/claim")->assertOk()->assertJsonPath('package.can_undo', true);
        $this->deleteJson("/api/supplements/packages/{$code}/claim")->assertOk()->assertJsonPath('package.can_claim', true);
        $this->postJson("/api/supplements/packages/{$code}/claim")->assertOk();
        $this->travel(25)->hours();
        $this->deleteJson("/api/supplements/packages/{$code}/claim")->assertStatus(422);
    }

    public function test_expired_or_unapproved_is_still_said(): void
    {
        $code = $this->code();
        Sanctum::actingAs($this->makeAthleteUser());
        $this->whey->update(['expiry_date' => now()->subDay()->toDateString()]);
        $this->scan($code)->assertJsonPath('result', 'expired');
        $this->whey->distributor->update(['approval_status' => 'rejected']);
        $this->scan($code)->assertJsonPath('result', 'unverified_distributor');
        $this->scan('FS-TUB-ZZZZZZZZZZZZZZZZ')->assertJsonPath('result', 'unknown')->assertJsonPath('package', null);
    }
}
