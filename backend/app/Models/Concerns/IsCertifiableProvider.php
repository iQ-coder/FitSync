<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

/**
 * Shared behaviour of trainers and nutritionists: certificate status,
 * public listing and rating.
 */
trait IsCertifiableProvider
{
    public const CERT_NOT_SUBMITTED = 'not_submitted';
    public const CERT_PENDING = 'pending';
    public const CERT_APPROVED = 'approved';
    public const CERT_REJECTED = 'rejected';

    public function isApproved(): bool
    {
        return $this->certification_status === self::CERT_APPROVED;
    }

    /** Only verified providers with an active account appear on the platform. */
    public function scopeListed(Builder $query): Builder
    {
        return $query->where('certification_status', self::CERT_APPROVED)
            ->whereHas('user', fn (Builder $q) => $q->where('is_active', true));
    }

    public function averageRating(): ?float
    {
        $avg = $this->reviews()->avg('rating');

        return $avg === null ? null : round((float) $avg, 1);
    }

    /** Card shown in search results and on the profile page. */
    public function toDirectoryArray(): array
    {
        $type = $this instanceof \App\Models\Trainer ? 'trainer' : 'nutritionist';

        return [
            'type' => $type,
            'id' => $this->getKey(),
            'user_id' => $this->user_id,
            'name' => $this->user?->name,
            'photo_url' => $this->user?->photoUrl(),
            'specialty' => $this->specialtyLabel(),
            'location' => $this->location,
            'session_price' => (float) $this->session_price,
            'experience_years' => (int) $this->experience_years,
            'bio' => $this->bio,
            'verified' => $this->isApproved(),
            'rating' => $this->reviews_avg_rating !== null
                ? round((float) $this->reviews_avg_rating, 1)
                : $this->averageRating(),
            'reviews_count' => (int) ($this->reviews_count ?? $this->reviews()->count()),
        ];
    }
}
