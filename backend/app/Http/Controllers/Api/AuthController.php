<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Athlete;
use App\Models\GymOwner;
use App\Models\Nutritionist;
use App\Models\OtpCode;
use App\Models\Trainer;
use App\Models\User;
use App\Services\OtpService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * Registration and secure login with two-factor authentication (OTP).
 *
 *   POST /register     -> account created, email verification code sent
 *   POST /login        -> password checked, login code sent
 *   POST /otp/verify   -> code checked, API token returned
 */
class AuthController extends Controller
{
    public function __construct(private OtpService $otp)
    {
    }

    public function register(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:150', Rule::unique('users', 'email')],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^\+?[0-9 ]{7,20}$/', Rule::unique('users', 'phone')],
            'password' => ['required', 'confirmed', Password::defaults()],
            'role' => ['required', Rule::in(User::SELF_REGISTER_ROLES)],
            'locale' => ['sometimes', Rule::in(['en', 'ar'])],
        ]);

        $user = DB::transaction(function () use ($data) {
            $user = new User([
                'name' => $data['name'],
                'email' => mb_strtolower($data['email']),
                'phone' => $data['phone'] ?? null,
                'password' => $data['password'],
                'locale' => $data['locale'] ?? 'en',
            ]);

            $user->forceFill([
                'role' => $data['role'],
                'is_active' => true,
                'password_changed_at' => now(),
            ])->save();

            match ($data['role']) {
                User::ROLE_ATHLETE => Athlete::create(['user_id' => $user->id]),
                User::ROLE_TRAINER => Trainer::create(['user_id' => $user->id]),
                User::ROLE_NUTRITIONIST => Nutritionist::create(['user_id' => $user->id]),
                User::ROLE_GYM_OWNER => GymOwner::create(['user_id' => $user->id]),
            };

            return $user;
        });

        return $this->challenge($user, OtpService::PURPOSE_VERIFY_EMAIL, 201);
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            // Email or phone number
            'login' => ['required_without:email', 'string', 'max:150'],
            'email' => ['sometimes', 'string', 'max:150'],
            'password' => ['required', 'string'],
        ]);

        $identifier = trim($data['login'] ?? $data['email']);

        $user = User::where('email', mb_strtolower($identifier))
            ->orWhere('phone', $identifier)
            ->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            return response()->json(['message' => 'Invalid credentials.'], 401);
        }

        if (! $user->is_active) {
            return response()->json(['message' => 'This account is deactivated.'], 403);
        }

        if ($user->email_verified_at === null) {
            return $this->challenge($user, OtpService::PURPOSE_VERIFY_EMAIL);
        }

        if (config('fitsync.otp.login_enabled')) {
            return $this->challenge($user, OtpService::PURPOSE_LOGIN);
        }

        return response()->json($this->authPayload($user));
    }

    public function verifyOtp(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'purpose' => ['required', Rule::in([OtpService::PURPOSE_LOGIN, OtpService::PURPOSE_VERIFY_EMAIL])],
            'code' => ['required', 'string', 'regex:/^\d{4,8}$/'],
        ]);

        $user = User::where('email', mb_strtolower($data['email']))->first();

        if (! $user || ! $user->is_active) {
            throw ValidationException::withMessages(['code' => ['The code is incorrect.']]);
        }

        $this->otp->verify($user, $data['purpose'], $data['code']);

        if ($data['purpose'] === OtpService::PURPOSE_VERIFY_EMAIL && $user->email_verified_at === null) {
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        return response()->json($this->authPayload($user));
    }

    public function resendOtp(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'purpose' => ['required', Rule::in([OtpService::PURPOSE_LOGIN, OtpService::PURPOSE_VERIFY_EMAIL])],
        ]);

        $user = User::where('email', mb_strtolower($data['email']))->first();
        $generic = ['message' => 'If the account exists, a new code has been sent.'];

        if (! $user || ! $user->is_active) {
            return response()->json($generic);
        }

        // A login code can only be re-sent after the password step was passed recently.
        $hasRecentChallenge = OtpCode::where('user_id', $user->id)
            ->where('purpose', $data['purpose'])
            ->where('created_at', '>=', now()->subMinutes(30))
            ->exists();

        if ($data['purpose'] === OtpService::PURPOSE_LOGIN && ! $hasRecentChallenge) {
            return response()->json($generic);
        }

        if ($data['purpose'] === OtpService::PURPOSE_VERIFY_EMAIL && $user->email_verified_at !== null) {
            return response()->json($generic);
        }

        $code = $this->otp->issue($user, $data['purpose']);

        return response()->json($generic + $this->devCode($code));
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['user' => self::userData($request->user())]);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->noContent();
    }

    private function challenge(User $user, string $purpose, int $status = 200): JsonResponse
    {
        $code = $this->otp->issue($user, $purpose);

        return response()->json([
            'otp_required' => true,
            'purpose' => $purpose,
            'email' => $user->email,
            'message' => $purpose === OtpService::PURPOSE_LOGIN
                ? 'We sent a login code to your email.'
                : 'We sent a verification code to your email.',
        ] + $this->devCode($code), $status);
    }

    /** Local, testing and demo only (after the password step): lets the demo run without a mail server. */
    private function devCode(string $code): array
    {
        return config('fitsync.otp.expose_in_response') && app()->environment('local', 'testing', 'demo')
            ? ['dev_code' => $code]
            : [];
    }

    private function authPayload(User $user): array
    {
        $token = $user->createToken('fitsync-web', ['*'], now()->addHours(12))->plainTextToken;

        return [
            'token_type' => 'Bearer',
            'token' => $token,
            'user' => self::userData($user),
        ];
    }

    /** The signed-in user with the profile of their role. */
    public static function userData(User $user): array
    {
        $user->loadMissing(['athlete', 'trainer', 'nutritionist', 'gymOwner']);

        $profile = match ($user->role) {
            User::ROLE_ATHLETE => $user->athlete ? [
                'athlete_id' => $user->athlete->athlete_id,
                'date_of_birth' => $user->athlete->date_of_birth?->format('Y-m-d'),
                'gender' => $user->athlete->gender,
                'fitness_goals' => $user->athlete->fitness_goals,
                'medical_conditions' => $user->athlete->medical_conditions,
                'location' => $user->athlete->location,
            ] : null,
            User::ROLE_TRAINER => $user->trainer ? [
                'trainer_id' => $user->trainer->trainer_id,
                'certification_status' => $user->trainer->certification_status,
                'specialization' => $user->trainer->specialization,
                'location' => $user->trainer->location,
                'session_price' => (float) $user->trainer->session_price,
                'experience_years' => $user->trainer->experience_years,
                'bio' => $user->trainer->bio,
            ] : null,
            User::ROLE_NUTRITIONIST => $user->nutritionist ? [
                'nutritionist_id' => $user->nutritionist->nutritionist_id,
                'certification_status' => $user->nutritionist->certification_status,
                'specialty' => $user->nutritionist->specialty,
                'location' => $user->nutritionist->location,
                'session_price' => (float) $user->nutritionist->session_price,
                'experience_years' => $user->nutritionist->experience_years,
                'bio' => $user->nutritionist->bio,
            ] : null,
            User::ROLE_GYM_OWNER => $user->gymOwner ? [
                'gym_owner_id' => $user->gymOwner->gym_owner_id,
            ] : null,
            default => null,
        };

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'photo_url' => $user->photoUrl(),
            'role' => $user->role,
            'locale' => $user->locale ?? 'en',
            'is_active' => (bool) $user->is_active,
            'email_verified' => $user->email_verified_at !== null,
            'password_expired' => $user->passwordExpired(),
            'profile' => $profile,
        ];
    }
}
