<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Trainers and nutritionists must have an approved certificate before they
 * can publish slots or create plans (use cases 3 and 5).
 */
class EnsureCertified
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->hasRole('trainer', 'nutritionist')) {
            $profile = $user->certifiableProfile();

            if (! $profile || ! $profile->isApproved()) {
                abort(403, 'Your certificate must be approved before you can do this.');
            }
        }

        return $next($request);
    }
}
