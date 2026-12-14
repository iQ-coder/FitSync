<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VerificationRequest extends Model
{
    protected $primaryKey = 'request_id';

    protected $fillable = [
        'trainer_id', 'nutritionist_id', 'reviewed_by_user_id', 'attempt_number',
        'status', 'rejection_reason', 'submitted_at', 'reviewed_at',
    ];

    protected $casts = [
        'submitted_at' => 'datetime',
        'reviewed_at' => 'datetime',
        'attempt_number' => 'integer',
    ];

    public function trainer(): BelongsTo
    {
        return $this->belongsTo(Trainer::class, 'trainer_id', 'trainer_id');
    }

    public function nutritionist(): BelongsTo
    {
        return $this->belongsTo(Nutritionist::class, 'nutritionist_id', 'nutritionist_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_user_id', 'id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(VerificationDocument::class, 'request_id', 'request_id');
    }

    public function profile(): Trainer|Nutritionist|null
    {
        return $this->trainer ?? $this->nutritionist;
    }

    public function toApiArray(): array
    {
        $profile = $this->profile();

        return [
            'request_id' => $this->request_id,
            'provider_type' => $this->trainer_id ? 'trainer' : 'nutritionist',
            'provider_name' => $profile?->user?->name,
            'provider_email' => $profile?->user?->email,
            'specialty' => $profile?->specialtyLabel(),
            'attempt_number' => $this->attempt_number,
            'status' => $this->status,
            'rejection_reason' => $this->rejection_reason,
            'submitted_at' => $this->submitted_at?->toIso8601String(),
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
            'reviewer' => $this->reviewer?->name,
            'documents' => $this->documents->map(fn (VerificationDocument $d) => [
                'document_id' => $d->document_id,
                'document_type' => $d->document_type,
                'file_type' => $d->file_type,
                'original_name' => $d->original_name,
                'uploaded_at' => $d->uploaded_at?->toIso8601String(),
            ])->values(),
        ];
    }
}
