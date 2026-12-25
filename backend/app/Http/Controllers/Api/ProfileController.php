<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AccountDeletionRequest;
use App\Models\User;
use App\Services\Notifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class ProfileController extends Controller
{
    /** Personal data + the role profile (FR 2). */
    public function update(Request $request): JsonResponse
    {
        $user = $request->user();

        $rules = [
            'name' => ['sometimes', 'string', 'max:120'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30', 'regex:/^\+?[0-9 ]{7,20}$/', Rule::unique('users', 'phone')->ignore($user->id)],
            'locale' => ['sometimes', Rule::in(['en', 'ar'])],
        ];

        $rules += match ($user->role) {
            User::ROLE_ATHLETE => [
                'date_of_birth' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'before:'.now(config('fitsync.timezone'))->toDateString(), 'after:1900-01-01'],
                'gender' => ['sometimes', 'nullable', Rule::in(['male', 'female'])],
                'fitness_goals' => ['sometimes', 'nullable', Rule::in(['muscle_gain', 'weight_loss', 'general_fitness'])],
                'medical_conditions' => ['sometimes', 'nullable', 'string', 'max:2000'],
                'location' => ['sometimes', 'nullable', 'string', 'max:120'],
            ],
            User::ROLE_TRAINER => [
                'specialization' => ['sometimes', 'nullable', 'string', 'max:120'],
                'location' => ['sometimes', 'nullable', 'string', 'max:120'],
                'session_price' => ['sometimes', 'numeric', 'min:0', 'max:100000000'],
                'experience_years' => ['sometimes', 'integer', 'min:0', 'max:80'],
                'bio' => ['sometimes', 'nullable', 'string', 'max:2000'],
            ],
            User::ROLE_NUTRITIONIST => [
                'specialty' => ['sometimes', 'nullable', 'string', 'max:120'],
                'location' => ['sometimes', 'nullable', 'string', 'max:120'],
                'session_price' => ['sometimes', 'numeric', 'min:0', 'max:100000000'],
                'experience_years' => ['sometimes', 'integer', 'min:0', 'max:80'],
                'bio' => ['sometimes', 'nullable', 'string', 'max:2000'],
            ],
            default => [],
        };

        $data = $request->validate($rules);

        $user->fill(array_intersect_key($data, array_flip(['name', 'phone', 'locale'])))->save();

        $profileData = array_diff_key($data, array_flip(['name', 'phone', 'locale']));
        $profile = match ($user->role) {
            User::ROLE_ATHLETE => $user->athlete,
            User::ROLE_TRAINER => $user->trainer,
            User::ROLE_NUTRITIONIST => $user->nutritionist,
            default => null,
        };

        if ($profile && $profileData) {
            $profile->fill($profileData)->save();
        }

        return response()->json([
            'message' => 'Profile updated.',
            'user' => AuthController::userData($user->fresh()),
        ]);
    }

    /** The app sends a small square picture; a new one replaces the old one. */
    public function storePhoto(Request $request): JsonResponse
    {
        $request->validate([
            'image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:max_width=1024,max_height=1024'],
        ]);

        $path = $request->file('image')->store('profile-photos', 'public');
        abort_if($path === false, 500, 'The photo could not be saved.');

        return $this->replacePhoto($request->user(), $path, 'Photo saved.');
    }

    public function destroyPhoto(Request $request): JsonResponse
    {
        return $this->replacePhoto($request->user(), null, 'Photo removed.');
    }

    private function replacePhoto(User $user, ?string $path, string $message): JsonResponse
    {
        $old = $user->photo_path;
        $user->forceFill(['photo_path' => $path])->save();

        if ($old) {
            Storage::disk('public')->delete($old);
        }

        return response()->json(['message' => $message, 'user' => AuthController::userData($user->fresh())]);
    }

    /** Strict password policy (length, complexity) and expiry reset. */
    public function changePassword(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->isSharedDemoAccount()) {
            return response()->json(['message' => 'This is a shared demo account, so this is switched off.'], 403);
        }

        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'confirmed', Password::defaults(), 'different:current_password'],
        ]);

        if (! Hash::check($data['current_password'], $user->password)) {
            throw ValidationException::withMessages(['current_password' => ['The current password is incorrect.']]);
        }

        $user->forceFill([
            'password' => $data['password'],
            'password_changed_at' => now(),
        ])->save();

        // Sign out every other device.
        $currentId = $user->currentAccessToken()?->id;
        $user->tokens()->when($currentId, fn ($q) => $q->where('id', '!=', $currentId))->delete();

        return response()->json([
            'message' => 'Password changed.',
            'user' => AuthController::userData($user->fresh()),
        ]);
    }

    public function deletionRequest(Request $request): JsonResponse
    {
        $req = AccountDeletionRequest::where('user_id', $request->user()->id)->latest('request_id')->first();

        return response()->json(['data' => $req]);
    }

    public function requestDeletion(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->isSharedDemoAccount()) {
            return response()->json(['message' => 'This is a shared demo account, so this is switched off.'], 403);
        }

        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $pending = AccountDeletionRequest::where('user_id', $user->id)->where('status', 'pending')->exists();
        if ($pending) {
            return response()->json(['message' => 'You already have a pending deletion request.'], 409);
        }

        $req = AccountDeletionRequest::create([
            'user_id' => $user->id,
            'status' => 'pending',
            'reason' => $data['reason'] ?? null,
            'requested_at' => now(),
        ]);

        Notifier::admins('Account deletion request', "{$user->name} asked to delete their account.", 'system', '/admin/deletion-requests');

        return response()->json(['message' => 'Your request was sent to the administrators.', 'data' => $req], 201);
    }
}
