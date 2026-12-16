<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PublicDemoTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORDS = ['current_password' => 'DemoPassword!123', 'password' => 'Changed!12345', 'password_confirmation' => 'Changed!12345'];

    public function test_shared_accounts_cannot_be_locked_by_visitors(): void
    {
        $this->app['env'] = 'demo';
        $this->seed(DatabaseSeeder::class);
        $athlete = User::where('email', 'athlete@example.test')->first();
        $visitor = User::factory()->create(['email' => 'visitor@mail.com']);

        Sanctum::actingAs($athlete);
        $this->putJson('/api/me/password', self::PASSWORDS)->assertForbidden();
        $this->postJson('/api/me/deletion-request')->assertForbidden();

        Sanctum::actingAs(User::where('role', 'admin')->first());
        $this->putJson("/api/admin/users/{$athlete->id}/active", ['is_active' => false])->assertForbidden();
        $this->putJson("/api/admin/users/{$visitor->id}/active", ['is_active' => false])->assertOk();
        $this->assertTrue((bool) $athlete->fresh()->is_active);
    }

    public function test_nothing_is_blocked_outside_the_demo_site(): void
    {
        $this->seed(DatabaseSeeder::class);
        Sanctum::actingAs(User::where('email', 'athlete@example.test')->first());
        $this->putJson('/api/me/password', self::PASSWORDS)->assertOk();
    }

    public function test_login_limit_counts_per_account(): void
    {
        $try = fn (string $login) => $this->postJson('/api/login', ['login' => $login, 'password' => 'wrong']);
        foreach (range(1, 5) as $i) {
            $try('one@mail.com')->assertUnauthorized();
        }
        $try('ONE@mail.com ')->assertTooManyRequests();
        $try('two@mail.com')->assertUnauthorized(); // somebody else on the same Wi-Fi
        foreach (range(1, 40) as $i) {
            $last = $try("guess{$i}@mail.com");
        }
        $last->assertTooManyRequests(); // one address trying many accounts
    }

    public function test_codes_stay_hidden_on_a_production_server(): void
    {
        config(['fitsync.otp.expose_in_response' => true]);
        $this->seed(DatabaseSeeder::class);
        $login = ['login' => 'athlete@example.test', 'password' => 'DemoPassword!123'];

        $this->app['env'] = 'production';
        $this->assertNull($this->postJson('/api/login', $login)->assertOk()->json('dev_code'));
        $this->app['env'] = 'demo';
        $this->assertNotNull($this->postJson('/api/login', $login)->assertOk()->json('dev_code'));
    }
}
