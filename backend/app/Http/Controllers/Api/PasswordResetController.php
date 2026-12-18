<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Notifier;
use App\Services\OtpService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * Forgotten password.
 *
 *   POST /password/forgot  -> a code is emailed (the answer never says whether the email has an account)
 *   POST /password/reset   -> code checked, new password saved, every device signed out
 */
class PasswordResetController extends Controller
{
    public function __construct(private OtpService $otp)
    {
    }

    public function forgot(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:150'],
        ]);

        $answer = ['message' => 'If an account uses this email, we sent it a code.'];
        $user = $this->resettable($data['email']);

        if (! $user) {
            return response()->json($answer);
        }

        $code = $this->otp->issue($user, OtpService::PURPOSE_RESET_PASSWORD);

        // Only on the developer's own computer and in tests: anyone could ask for
        // a reset, so the code is never shown on the public demo.
        if (config('fitsync.otp.expose_in_response') && app()->environment('local', 'testing')) {
            $answer['dev_code'] = $code;
        }

        return response()->json($answer);
    }

    public function reset(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:150'],
            'code' => ['required', 'string', 'regex:/^\d{4,8}$/'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        $user = $this->resettable($data['email']);

        if (! $user) {
            throw ValidationException::withMessages(['code' => ['The code is incorrect.']]);
        }

        $this->otp->verify($user, OtpService::PURPOSE_RESET_PASSWORD, $data['code']);

        DB::transaction(function () use ($user, $data) {
            $user->forceFill([
                'password' => $data['password'],
                'password_changed_at' => now(),
                // The code reached their inbox, so the email is theirs.
                'email_verified_at' => $user->email_verified_at ?? now(),
            ])->save();

            // Whoever knew the old password is signed out everywhere.
            $user->tokens()->delete();
        });

        Notifier::send(
            $user,
            'Password changed',
            'Your password was reset with a code sent to your email. If this was not you, contact the FitSync team.',
            'system',
            '/settings',
        );

        return response()->json(['message' => 'Your password was changed. You can sign in now.']);
    }

    /** An active account that may reset its password, or null. */
    private function resettable(string $email): ?User
    {
        $user = User::where('email', mb_strtolower(trim($email)))->first();

        // Shared demo accounts keep the password everyone uses.
        if (! $user || ! $user->is_active || $user->isSharedDemoAccount()) {
            return null;
        }

        return $user;
    }
}
