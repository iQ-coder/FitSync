<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Nutritionist;
use App\Models\Trainer;
use App\Models\User;
use App\Models\VerificationDocument;
use App\Models\VerificationRequest;
use App\Services\Notifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * Use case 5 "Submit & Review Certificate".
 * Trainers/nutritionists upload documents; a verification admin approves
 * or rejects them with a reason. After one rejection a single corrected
 * re-upload is allowed.
 */
class VerificationController extends Controller
{
    /** The provider's own verification history. */
    public function mine(Request $request): JsonResponse
    {
        $profile = $request->user()->certifiableProfile();
        abort_unless($profile, 403);

        $requests = $profile->verificationRequests()->with(['documents', 'reviewer'])->latest('request_id')->get();
        $maxAttempts = (int) config('fitsync.verification.max_attempts');
        $latest = $requests->first();

        return response()->json([
            'certification_status' => $profile->certification_status,
            'attempts_used' => $requests->count(),
            'max_attempts' => $maxAttempts,
            'can_submit' => $this->canSubmit($latest, $requests->count(), $maxAttempts),
            'data' => $requests->map(fn (VerificationRequest $r) => $r->toApiArray())->values(),
        ]);
    }

    public function submit(Request $request): JsonResponse
    {
        $user = $request->user();
        $profile = $user->certifiableProfile();
        abort_unless($profile, 403);

        $maxKb = (int) config('fitsync.verification.max_file_kb');

        $data = $request->validate([
            'documents' => ['required', 'array', 'min:1', 'max:5'],
            'documents.*.file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'extensions:pdf,jpg,jpeg,png', "max:{$maxKb}"],
            'documents.*.document_type' => ['required', Rule::in(['certificate', 'license', 'id_card', 'other'])],
        ]);

        $previous = $profile->verificationRequests()->latest('request_id')->get();
        $maxAttempts = (int) config('fitsync.verification.max_attempts');

        if (! $this->canSubmit($previous->first(), $previous->count(), $maxAttempts)) {
            $msg = match ($previous->first()?->status) {
                'pending' => 'Your documents are already under review.',
                'approved' => 'Your account is already verified.',
                default => 'You have used all allowed submissions. Please contact support.',
            };

            return response()->json(['message' => $msg], 409);
        }

        $stored = [];

        try {
            $verification = DB::transaction(function () use ($profile, $previous, $data, &$stored) {
                $verification = VerificationRequest::create([
                    'trainer_id' => $profile instanceof Trainer ? $profile->trainer_id : null,
                    'nutritionist_id' => $profile instanceof Nutritionist ? $profile->nutritionist_id : null,
                    'attempt_number' => $previous->count() + 1,
                    'status' => 'pending',
                    'submitted_at' => now(),
                ]);

                foreach ($data['documents'] as $doc) {
                    $file = $doc['file'];
                    $path = $file->store('verification/'.$verification->request_id, 'local');
                    $stored[] = $path;

                    VerificationDocument::create([
                        'request_id' => $verification->request_id,
                        'document_type' => $doc['document_type'],
                        'file_url' => $path,
                        'file_type' => strtolower($file->getClientOriginalExtension()),
                        'original_name' => mb_substr($file->getClientOriginalName(), 0, 200),
                        'uploaded_at' => now(),
                    ]);
                }

                $profile->forceFill(['certification_status' => 'pending'])->save();

                return $verification;
            });
        } catch (\Throwable $e) {
            foreach ($stored as $path) {
                Storage::disk('local')->delete($path);
            }
            throw $e;
        }

        Notifier::admins(
            'New certificate to review',
            "{$user->name} submitted documents for verification.",
            'verification',
            '/admin/verifications'
        );

        return response()->json([
            'message' => 'Documents submitted. You will be notified after the review.',
            'data' => $verification->load('documents')->toApiArray(),
        ], 201);
    }

    /** Admin queue. */
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'status' => ['sometimes', Rule::in(['pending', 'approved', 'rejected', 'all'])],
        ]);

        $status = $data['status'] ?? 'pending';

        $requests = VerificationRequest::with(['documents', 'reviewer', 'trainer.user', 'nutritionist.user'])
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->orderBy('submitted_at')
            ->get();

        return response()->json([
            'data' => $requests->map(fn (VerificationRequest $r) => $r->toApiArray())->values(),
        ]);
    }

    public function approve(Request $request, string $id): JsonResponse
    {
        $verification = VerificationRequest::with(['trainer.user', 'nutritionist.user'])->findOrFail($id);

        if ($verification->status !== 'pending') {
            return response()->json(['message' => 'This request was already reviewed.'], 409);
        }

        DB::transaction(function () use ($verification, $request) {
            $verification->update([
                'status' => 'approved',
                'reviewed_by_user_id' => $request->user()->id,
                'reviewed_at' => now(),
                'rejection_reason' => null,
            ]);

            $verification->profile()->forceFill(['certification_status' => 'approved'])->save();
        });

        Notifier::send(
            $verification->profile()->user_id,
            'You are verified!',
            'Your certificate was approved. Your profile now shows the verified badge and you can offer sessions.',
            'verification',
            '/verification'
        );

        return response()->json([
            'message' => 'Provider approved.',
            'data' => $verification->fresh(['documents', 'reviewer', 'trainer.user', 'nutritionist.user'])->toApiArray(),
        ]);
    }

    public function reject(Request $request, string $id): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        $verification = VerificationRequest::with(['trainer.user', 'nutritionist.user'])->findOrFail($id);

        if ($verification->status !== 'pending') {
            return response()->json(['message' => 'This request was already reviewed.'], 409);
        }

        DB::transaction(function () use ($verification, $request, $data) {
            $verification->update([
                'status' => 'rejected',
                'reviewed_by_user_id' => $request->user()->id,
                'reviewed_at' => now(),
                'rejection_reason' => $data['reason'],
            ]);

            $verification->profile()->forceFill(['certification_status' => 'rejected'])->save();
        });

        $canRetry = $verification->attempt_number < (int) config('fitsync.verification.max_attempts');

        Notifier::send(
            $verification->profile()->user_id,
            'Certificate rejected',
            'Reason: '.$data['reason'].($canRetry ? ' You can upload corrected documents once more.' : ''),
            'verification',
            '/verification'
        );

        return response()->json([
            'message' => 'Request rejected.',
            'data' => $verification->fresh(['documents', 'reviewer', 'trainer.user', 'nutritionist.user'])->toApiArray(),
        ]);
    }

    /** Download a document: the admin reviewers or the provider who uploaded it. */
    public function download(Request $request, string $documentId)
    {
        $document = VerificationDocument::with('request.trainer', 'request.nutritionist')->findOrFail($documentId);
        $user = $request->user();

        $isOwner = $document->request->profile()?->user_id === $user->id;
        abort_unless($isOwner || $user->hasRole(User::ROLE_ADMIN), 403);
        abort_unless(Storage::disk('local')->exists($document->file_url), 404);

        return Storage::disk('local')->download($document->file_url, $document->original_name);
    }

    private function canSubmit(?VerificationRequest $latest, int $count, int $maxAttempts): bool
    {
        if (! $latest) {
            return true;
        }

        return $latest->status === 'rejected' && $count < $maxAttempts;
    }
}
