<?php

namespace Tests\Feature;

use App\Models\OtpCode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    private const STRONG = 'Str0ng!Pass';

    protected function setUp(): void
    {
        parent::setUp();
        config(['fitsync.otp.expose_in_response' => true, 'fitsync.otp.login_enabled' => true]);
    }

    public function test_register_requires_email_code_then_returns_a_token(): void
    {
        $res = $this->postJson('/api/register', [
            'name' => 'New Athlete',
            'email' => 'New@Example.test',
            'password' => self::STRONG,
            'password_confirmation' => self::STRONG,
            'role' => 'athlete',
        ])->assertCreated()
            ->assertJson(['otp_required' => true, 'purpose' => 'verify_email', 'email' => 'new@example.test']);

        $user = User::where('email', 'new@example.test')->first();
        $this->assertNotNull($user->athlete);
        $this->assertNull($user->email_verified_at);

        $this->postJson('/api/otp/verify', [
            'email' => 'new@example.test',
            'purpose' => 'verify_email',
            'code' => $res->json('dev_code'),
        ])->assertOk()
            ->assertJsonStructure(['token', 'user' => ['id', 'role', 'profile']])
            ->assertJsonPath('user.role', 'athlete');

        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_admin_role_cannot_be_self_registered(): void
    {
        $this->postJson('/api/register', [
            'name' => 'Hacker',
            'email' => 'h@example.test',
            'password' => self::STRONG,
            'password_confirmation' => self::STRONG,
            'role' => 'admin',
        ])->assertUnprocessable()->assertJsonValidationErrors('role');
    }

    public function test_weak_passwords_are_rejected(): void
    {
        foreach (['short1!', 'alllowercase1!', 'NoNumbers!!', 'NoSymbols123'] as $weak) {
            $this->postJson('/api/register', [
                'name' => 'X',
                'email' => 'x'.uniqid().'@example.test',
                'password' => $weak,
                'password_confirmation' => $weak,
                'role' => 'athlete',
            ])->assertUnprocessable()->assertJsonValidationErrors('password');
        }
    }

    public function test_login_is_two_factor(): void
    {
        $user = $this->makeAthleteUser(['email' => 'a@example.test', 'password' => self::STRONG]);

        $res = $this->postJson('/api/login', ['login' => 'a@example.test', 'password' => self::STRONG])
            ->assertOk()
            ->assertJson(['otp_required' => true, 'purpose' => 'login'])
            ->assertJsonMissing(['token']);

        $this->postJson('/api/otp/verify', ['email' => 'a@example.test', 'purpose' => 'login', 'code' => $res->json('dev_code')])
            ->assertOk()
            ->assertJsonPath('user.id', $user->id);
    }

    public function test_login_with_phone_number(): void
    {
        $this->makeAthleteUser(['email' => 'p@example.test', 'password' => self::STRONG, 'phone' => '+963944111222']);

        $this->postJson('/api/login', ['login' => '+963944111222', 'password' => self::STRONG])
            ->assertOk()->assertJson(['otp_required' => true]);
    }

    public function test_wrong_password_and_inactive_accounts_are_refused(): void
    {
        $user = $this->makeAthleteUser(['email' => 'b@example.test', 'password' => self::STRONG]);

        $this->postJson('/api/login', ['login' => 'b@example.test', 'password' => 'Wrong!Pass1'])->assertUnauthorized();

        $user->forceFill(['is_active' => false])->save();
        $this->postJson('/api/login', ['login' => 'b@example.test', 'password' => self::STRONG])->assertForbidden();
    }

    public function test_otp_is_single_use_and_locks_after_too_many_attempts(): void
    {
        $this->makeAthleteUser(['email' => 'c@example.test', 'password' => self::STRONG]);
        $code = $this->postJson('/api/login', ['login' => 'c@example.test', 'password' => self::STRONG])->json('dev_code');
        $wrong = $code === '000000' ? '111111' : '000000';

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/otp/verify', ['email' => 'c@example.test', 'purpose' => 'login', 'code' => $wrong])
                ->assertUnprocessable();
        }

        // Even the right code no longer works after 5 failures.
        $this->postJson('/api/otp/verify', ['email' => 'c@example.test', 'purpose' => 'login', 'code' => $code])
            ->assertUnprocessable();
    }

    public function test_expired_otp_is_refused(): void
    {
        $this->makeAthleteUser(['email' => 'd@example.test', 'password' => self::STRONG]);
        $code = $this->postJson('/api/login', ['login' => 'd@example.test', 'password' => self::STRONG])->json('dev_code');

        OtpCode::query()->update(['expires_at' => now()->subMinute()]);

        $this->postJson('/api/otp/verify', ['email' => 'd@example.test', 'purpose' => 'login', 'code' => $code])
            ->assertUnprocessable()->assertJsonValidationErrors('code');
    }

    public function test_otp_is_hidden_when_exposure_is_off(): void
    {
        config(['fitsync.otp.expose_in_response' => false]);
        $this->makeAthleteUser(['email' => 'e@example.test', 'password' => self::STRONG]);

        $this->postJson('/api/login', ['login' => 'e@example.test', 'password' => self::STRONG])
            ->assertOk()->assertJsonMissingPath('dev_code');
    }

    public function test_protected_routes_need_a_token_and_the_right_role(): void
    {
        // Routes that used to be open for testing are protected now.
        $this->getJson('/api/meal-logs?date=2026-01-01')->assertUnauthorized();
        $this->getJson('/api/progress')->assertUnauthorized();
        $this->getJson('/api/foods')->assertUnauthorized();

        Sanctum::actingAs($this->makeTrainer());
        $this->getJson('/api/progress')->assertForbidden();
        $this->getJson('/api/admin/users')->assertForbidden();
    }

    public function test_deactivated_user_with_a_token_is_blocked(): void
    {
        $user = $this->makeAthleteUser();
        $user->forceFill(['is_active' => false])->save();
        Sanctum::actingAs($user);

        $this->getJson('/api/me')->assertForbidden();
    }

    public function test_profile_update_encrypts_medical_conditions(): void
    {
        $user = $this->makeAthleteUser();
        Sanctum::actingAs($user);

        $this->putJson('/api/me/profile', [
            'name' => 'Omar',
            'gender' => 'male',
            'fitness_goals' => 'weight_loss',
            'medical_conditions' => 'Type 1 diabetes',
            'date_of_birth' => '2000-01-01',
        ])->assertOk()->assertJsonPath('user.profile.medical_conditions', 'Type 1 diabetes');

        $raw = \DB::table('athletes')->where('user_id', $user->id)->value('medical_conditions');
        $this->assertStringNotContainsString('diabetes', $raw);
    }

    public function test_change_password_checks_the_current_one(): void
    {
        $user = $this->makeAthleteUser(['password' => self::STRONG]);
        Sanctum::actingAs($user);

        $this->putJson('/api/me/password', [
            'current_password' => 'Wrong!Pass1',
            'password' => 'N3w!Password',
            'password_confirmation' => 'N3w!Password',
        ])->assertUnprocessable()->assertJsonValidationErrors('current_password');

        $this->putJson('/api/me/password', [
            'current_password' => self::STRONG,
            'password' => 'N3w!Password',
            'password_confirmation' => 'N3w!Password',
        ])->assertOk()->assertJsonPath('user.password_expired', false);
    }

    public function test_password_expiry_is_reported(): void
    {
        $user = $this->makeAthleteUser();
        $user->forceFill(['password_changed_at' => now()->subDays(200)])->save();
        Sanctum::actingAs($user);

        $this->getJson('/api/me')->assertOk()->assertJsonPath('user.password_expired', true);
    }

    public function test_account_deletion_request_flow(): void
    {
        $admin = $this->makeUser('admin');
        $user = $this->makeAthleteUser(['email' => 'leave@example.test']);

        Sanctum::actingAs($user);
        $this->postJson('/api/me/deletion-request', ['reason' => 'Moving abroad'])->assertCreated();
        $this->postJson('/api/me/deletion-request')->assertStatus(409);

        Sanctum::actingAs($admin);
        $id = $this->getJson('/api/admin/deletion-requests')->assertOk()->json('data.0.request_id');
        $this->postJson("/api/admin/deletion-requests/{$id}", ['decision' => 'approve'])->assertOk();

        $user->refresh();
        $this->assertFalse($user->is_active);
        $this->assertNotSame('leave@example.test', $user->email);
    }
}
