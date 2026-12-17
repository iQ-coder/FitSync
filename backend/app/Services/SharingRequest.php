<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** A trainer or nutritionist asking to see an athlete's data. Nothing is shared until the athlete accepts. */
class SharingRequest
{
    /**
     * Saves the request, or returns the reason why it cannot be sent.
     *
     * @param  BelongsToMany  $providers  the athlete's trainers() or nutritionists()
     */
    public static function ask(BelongsToMany $providers, int $providerId, string $alreadyLinked): ?string
    {
        $link = (clone $providers)->find($providerId)?->pivot;

        $problem = match (true) {
            $link?->status === 'active' => $alreadyLinked,
            $link?->status === 'pending' => 'You already asked this athlete. Wait for their answer.',
            $link !== null && $link->updated_at?->gt(now()->subDays(7)) => 'This athlete said no recently. You can ask again a week after their answer.',
            default => null,
        };

        if (! $problem) {
            $providers->syncWithoutDetaching([$providerId => [
                'status' => 'pending',
                'start_date' => now(config('fitsync.timezone'))->toDateString(),
            ]]);
        }

        return $problem;
    }
}
