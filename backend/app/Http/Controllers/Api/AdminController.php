<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AccountDeletionRequest;
use App\Models\Booking;
use App\Models\Gym;
use App\Models\Payment;
use App\Models\SupplementScan;
use App\Models\User;
use App\Models\VerificationRequest;
use App\Services\Notifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Platform administration: users, account deletion requests, overview. */
class AdminController extends Controller
{
    public function users(Request $request): JsonResponse
    {
        $data = $request->validate([
            'q' => ['sometimes', 'nullable', 'string', 'max:100'],
            'role' => ['sometimes', 'nullable', Rule::in(['athlete', 'trainer', 'nutritionist', 'gym_owner', 'admin'])],
        ]);

        $users = User::query()
            ->when($data['q'] ?? null, fn ($q, $term) => $q->where(fn ($w) => $w
                ->where('name', 'like', "%{$term}%")
                ->orWhere('email', 'like', "%{$term}%")))
            ->when($data['role'] ?? null, fn ($q, $role) => $q->where('role', $role))
            ->orderBy('name')
            ->limit(500)
            ->get(['id', 'name', 'email', 'phone', 'role', 'is_active', 'email_verified_at', 'created_at']);

        return response()->json(['data' => $users]);
    }

    public function setActive(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['is_active' => ['required', 'boolean']]);
        $user = User::findOrFail($id);

        if ($user->id === $request->user()->id) {
            return response()->json(['message' => 'You cannot deactivate your own account.'], 409);
        }

        if ($user->isSharedDemoAccount()) {
            return response()->json(['message' => 'This is a shared demo account, so this is switched off.'], 403);
        }

        $user->forceFill(['is_active' => $data['is_active']])->save();

        if (! $data['is_active']) {
            $user->tokens()->delete();
        }

        return response()->json(['message' => $data['is_active'] ? 'Account activated.' : 'Account deactivated.', 'data' => $user]);
    }

    public function deletionRequests(): JsonResponse
    {
        $requests = AccountDeletionRequest::with('user:id,name,email,role')
            ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")
            ->latest('requested_at')
            ->get();

        return response()->json(['data' => $requests]);
    }

    /**
     * Approving a deletion deactivates the account and anonymises its
     * personal data; records needed for invoices and history are kept.
     */
    public function processDeletion(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['decision' => ['required', Rule::in(['approve', 'reject'])]]);
        $req = AccountDeletionRequest::with('user')->findOrFail($id);

        if ($req->status !== 'pending') {
            return response()->json(['message' => 'This request was already processed.'], 409);
        }

        if ($data['decision'] === 'reject') {
            $req->update(['status' => 'rejected', 'processed_at' => now()]);
            Notifier::send($req->user_id, 'Deletion request', 'Your account deletion request was declined. Contact support for details.');

            return response()->json(['message' => 'Request rejected.', 'data' => $req->fresh('user')]);
        }

        if ($req->user->isSharedDemoAccount()) {
            return response()->json(['message' => 'This is a shared demo account, so this is switched off.'], 403);
        }

        $photo = $req->user->photo_path;

        DB::transaction(function () use ($req) {
            $user = $req->user;

            $user->tokens()->delete();
            $user->forceFill([
                'name' => 'Deleted user',
                'email' => 'deleted-'.$user->id.'-'.Str::lower(Str::random(8)).'@deleted.fitsync',
                'phone' => null,
                'photo_path' => null,
                'is_active' => false,
                'password' => Str::random(40),
            ])->save();

            if ($user->athlete) {
                $user->athlete->forceFill([
                    'date_of_birth' => null,
                    'gender' => null,
                    'medical_conditions' => null,
                    'location' => null,
                ])->save();
            }

            $req->update(['status' => 'approved', 'processed_at' => now()]);
        });

        if ($photo) {
            Storage::disk('public')->delete($photo);
        }

        return response()->json(['message' => 'Account deleted (deactivated and anonymised).', 'data' => $req->fresh('user')]);
    }

    public function overview(): JsonResponse
    {
        return response()->json([
            'users_by_role' => User::select('role', DB::raw('COUNT(*) as total'))->groupBy('role')->pluck('total', 'role'),
            'pending_verifications' => VerificationRequest::where('status', 'pending')->count(),
            'pending_deletions' => AccountDeletionRequest::where('status', 'pending')->count(),
            'active_gyms' => Gym::where('is_active', true)->count(),
            'bookings_this_month' => Booking::where('created_at', '>=', now()->startOfMonth())->count(),
            'revenue_this_month' => Payment::earnedSum(Payment::where('payment_date', '>=', now()->startOfMonth())),
            'scans_this_month' => SupplementScan::where('scan_date', '>=', now()->startOfMonth())->count(),
            'suspicious_scans_this_month' => SupplementScan::where('scan_date', '>=', now()->startOfMonth())
                ->whereIn('verification_result', ['unknown', 'expired', 'unverified_distributor', 'already_claimed', 'checks_failed'])->count(),
        ]);
    }
}
