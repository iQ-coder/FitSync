<?php

namespace App\Services;

use App\Models\OtpCode;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/**
 * One-time codes for two-factor login and email verification.
 * Codes are stored hashed, expire after a few minutes, allow a limited
 * number of attempts and can be used once.
 */
class OtpService
{
    public const PURPOSE_LOGIN = 'login';
    public const PURPOSE_VERIFY_EMAIL = 'verify_email';
    public const PURPOSE_RESET_PASSWORD = 'reset_password';

    /**
     * Creates a code, invalidates older unused codes for the same purpose
     * and delivers it. Returns the plain code (only exposed to the client
     * when config fitsync.otp.expose_in_response is on).
     */
    public function issue(User $user, string $purpose): string
    {
        $length = (int) config('fitsync.otp.length', 6);
        $code = str_pad((string) random_int(0, 10 ** $length - 1), $length, '0', STR_PAD_LEFT);

        OtpCode::where('user_id', $user->id)
            ->where('purpose', $purpose)
            ->where('is_used', false)
            ->update(['is_used' => true]);

        OtpCode::create([
            'user_id' => $user->id,
            'code_hash' => Hash::make($code),
            'purpose' => $purpose,
            'destination' => $user->email,
            'expires_at' => now()->addMinutes((int) config('fitsync.otp.ttl_minutes', 10)),
            'is_used' => false,
            'attempts' => 0,
        ]);

        $this->deliver($user, $code, $purpose);

        return $code;
    }

    /**
     * @throws ValidationException when the code is wrong, expired or used up.
     */
    public function verify(User $user, string $purpose, string $code): void
    {
        $otp = OtpCode::where('user_id', $user->id)
            ->where('purpose', $purpose)
            ->where('is_used', false)
            ->latest('otp_id')
            ->first();

        $fail = fn (string $msg) => throw ValidationException::withMessages(['code' => [$msg]]);

        if (! $otp) {
            $fail('No active code. Please request a new one.');
        }

        if ($otp->expires_at->isPast()) {
            $otp->update(['is_used' => true]);
            $fail('This code has expired. Please request a new one.');
        }

        if ($otp->attempts >= (int) config('fitsync.otp.max_attempts', 5)) {
            $otp->update(['is_used' => true]);
            $fail('Too many wrong attempts. Please request a new code.');
        }

        if (! Hash::check($code, $otp->code_hash)) {
            $otp->increment('attempts');
            $fail('The code is incorrect.');
        }

        $otp->update(['is_used' => true]);
    }

    private function deliver(User $user, string $code, string $purpose): void
    {
        $subject = match ($purpose) {
            self::PURPOSE_LOGIN => 'Your FitSync login code',
            self::PURPOSE_RESET_PASSWORD => 'Reset your FitSync password',
            default => 'Verify your FitSync email',
        };

        $intro = $purpose === self::PURPOSE_RESET_PASSWORD
            ? "Someone asked to reset the password of your FitSync account.\nYour code is: {$code}\n\n"
            : "Your FitSync verification code is: {$code}\n\n";

        $body = $intro
            .'It expires in '.config('fitsync.otp.ttl_minutes', 10).' minutes. '
            .'If you did not request it, you can ignore this email; your password stays the same.';

        try {
            Mail::raw($body, function ($message) use ($user, $subject) {
                $message->to($user->email)->subject($subject);
            });
        } catch (\Throwable $e) {
            // Delivery problems must not leak details or block the flow; the
            // user can request a new code.
            Log::warning('OTP delivery failed', ['user_id' => $user->id, 'error' => $e->getMessage()]);
        }
    }
}
