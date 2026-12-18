<?php

namespace Tests\Feature;

use App\Models\OtpCode;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    private const OLD = 'Old!Pass123';
    private const NEW = 'N3w!Password';

    protected function setUp(): void
    {
        parent::setUp();
        config(['fitsync.otp.expose_in_response' => true, 'fitsync.otp.login_enabled' => true]);
    }

    private function reset(string $email, string $code, string $password = self::NEW)
    {
        return $this->postJson('/api/password/reset', [
            'email' => $email,
            'code' => $code,
            'password' => $password,
            'password_confirmation' => $password,
        ]);
    }

    public function test_a_forgotten_password_can_be_reset_with_the_emailed_code(): void
    {
        $user = $this->makeAthleteUser(['email' => 'a@example.test', 'password' => self::OLD]);
        $user->createToken('phone');
        $user->createToken('laptop');

        $code = $this->postJson('/api/password/forgot', ['email' => ' A@Example.test '])
            ->assertOk()
            ->assertJsonPath('message', 'If an account uses this email, we sent it a code.')
            ->json('dev_code');

        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);

        $this->reset('a@example.test', $code)
            ->assertOk()
            ->assertJsonPath('message', 'Your password was changed. You can sign in now.');

        $user->refresh();
        $this->assertTrue(Hash::check(self::NEW, $user->password));
        $this->assertSame(0, $user->tokens()->count(), 'every device is signed out');
        $this->assertTrue($user->password_changed_at->isToday());
        $this->assertTrue(UserNotification::where('user_id', $user->id)->where('title', 'Password changed')->exists());

        // The code works once.
        $this->reset('a@example.test', $code, 'An0ther!Pass')->assertUnprocessable()->assertJsonValidationErrors('code');

        // Old password no longer works, new one does.
        $this->postJson('/api/login', ['login' => 'a@example.test', 'password' => self::OLD])->assertStatus(401);
        $this->postJson('/api/login', ['login' => 'a@example.test', 'password' => self::NEW])
            ->assertOk()->assertJson(['otp_required' => true, 'purpose' => 'login']);
    }

    public function test_the_answer_does_not_tell_whether_an_email_has_an_account(): void
    {
        $known = $this->postJson('/api/password/forgot', ['email' => 'nobody@example.test'])->assertOk();

        $this->assertSame(['message' => 'If an account uses this email, we sent it a code.'], $known->json());
        $this->assertSame(0, OtpCode::count());
    }

    public function test_a_wrong_code_is_refused_and_attempts_are_limited(): void
    {
        $user = $this->makeAthleteUser(['email' => 'a@example.test', 'password' => self::OLD]);
        $code = $this->postJson('/api/password/forgot', ['email' => 'a@example.test'])->json('dev_code');
        $wrong = $code === '000000' ? '111111' : '000000';

        for ($i = 0; $i < 5; $i++) {
            $this->reset('a@example.test', $wrong)->assertUnprocessable()->assertJsonValidationErrors('code');
        }

        // After 5 wrong tries even the right code is refused.
        $this->reset('a@example.test', $code)->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->assertTrue(Hash::check(self::OLD, $user->fresh()->password));
    }

    public function test_an_expired_code_is_refused(): void
    {
        $user = $this->makeAthleteUser(['email' => 'a@example.test', 'password' => self::OLD]);
        $code = $this->postJson('/api/password/forgot', ['email' => 'a@example.test'])->json('dev_code');

        $this->travel(11)->minutes();

        $this->reset('a@example.test', $code)->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->assertTrue(Hash::check(self::OLD, $user->fresh()->password));
    }

    public function test_a_weak_new_password_is_refused_without_using_up_the_code(): void
    {
        $user = $this->makeAthleteUser(['email' => 'a@example.test', 'password' => self::OLD]);
        $code = $this->postJson('/api/password/forgot', ['email' => 'a@example.test'])->json('dev_code');

        $this->reset('a@example.test', $code, 'weakpass')->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->reset('a@example.test', $code)->assertOk();
    }

    public function test_reset_codes_cannot_be_used_to_sign_in_and_login_codes_cannot_reset(): void
    {
        $this->makeAthleteUser(['email' => 'a@example.test', 'password' => self::OLD]);

        $resetCode = $this->postJson('/api/password/forgot', ['email' => 'a@example.test'])->json('dev_code');
        $this->postJson('/api/otp/verify', ['email' => 'a@example.test', 'purpose' => 'reset_password', 'code' => $resetCode])
            ->assertUnprocessable();
        $this->postJson('/api/otp/verify', ['email' => 'a@example.test', 'purpose' => 'login', 'code' => $resetCode])
            ->assertUnprocessable();

        $loginCode = $this->postJson('/api/login', ['login' => 'a@example.test', 'password' => self::OLD])->json('dev_code');
        $this->reset('a@example.test', $loginCode)->assertUnprocessable()->assertJsonValidationErrors('code');
    }

    public function test_a_deactivated_account_cannot_reset(): void
    {
        $user = $this->makeAthleteUser(['email' => 'a@example.test', 'password' => self::OLD]);
        $user->forceFill(['is_active' => false])->save();

        $this->postJson('/api/password/forgot', ['email' => 'a@example.test'])->assertOk()->assertJsonMissingPath('dev_code');
        $this->assertSame(0, OtpCode::count());
    }

    public function test_on_the_public_demo_codes_stay_hidden_and_shared_accounts_cannot_reset(): void
    {
        $this->app['env'] = 'demo';

        $shared = $this->makeAthleteUser(['email' => 'athlete@example.test', 'password' => self::OLD]);
        $this->postJson('/api/password/forgot', ['email' => 'athlete@example.test'])->assertOk()->assertJsonMissingPath('dev_code');
        $this->assertSame(0, OtpCode::where('user_id', $shared->id)->count());

        $visitor = $this->makeAthleteUser(['email' => 'visitor@mail.com', 'password' => self::OLD]);
        $this->postJson('/api/password/forgot', ['email' => 'visitor@mail.com'])->assertOk()->assertJsonMissingPath('dev_code');
        $this->assertSame(1, OtpCode::where('user_id', $visitor->id)->count(), 'the code is emailed');
    }

    public function test_asking_for_codes_is_rate_limited(): void
    {
        $this->makeAthleteUser(['email' => 'a@example.test', 'password' => self::OLD]);

        for ($i = 0; $i < 3; $i++) {
            $this->postJson('/api/password/forgot', ['email' => 'a@example.test'])->assertOk();
        }
        $this->postJson('/api/password/forgot', ['email' => 'a@example.test'])->assertStatus(429);
    }

    public function test_a_new_code_replaces_the_previous_one(): void
    {
        $this->makeAthleteUser(['email' => 'a@example.test', 'password' => self::OLD]);
        $first = $this->postJson('/api/password/forgot', ['email' => 'a@example.test'])->json('dev_code');
        $second = $this->postJson('/api/password/forgot', ['email' => 'a@example.test'])->json('dev_code');

        if ($first !== $second) {
            $this->reset('a@example.test', $first)->assertUnprocessable();
        }
        $this->reset('a@example.test', $second)->assertOk();
    }
}
