<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Strict password policy: at least 8 characters with upper and lower
        // case letters, a number and a symbol. Expiry is enforced through
        // users.password_changed_at (config fitsync.password.max_age_days).
        Password::defaults(fn () => Password::min(8)
            ->letters()
            ->mixedCase()
            ->numbers()
            ->symbols());

        // Guessing is limited per account, so people on the same Wi-Fi do not block
        // each other; a second, wider limit stops one address from trying many accounts.
        foreach (['login' => 5, 'otp-verify' => 10, 'otp-resend' => 3, 'password-forgot' => 3, 'password-reset' => 10] as $name => $perMinute) {
            RateLimiter::for($name, function (Request $request) use ($name, $perMinute) {
                $account = $request->input('login') ?? $request->input('email');
                $account = is_string($account) ? mb_strtolower(trim($account)) : '';

                return [
                    Limit::perMinute($perMinute)->by("{$name}|{$request->ip()}|{$account}"),
                    Limit::perMinute($perMinute * 8)->by("{$name}|{$request->ip()}"),
                ];
            });
        }
    }
}
