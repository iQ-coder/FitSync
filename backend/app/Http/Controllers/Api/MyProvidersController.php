<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Athlete;
use App\Models\Nutritionist;
use App\Models\Trainer;
use App\Services\Notifier;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The athlete decides which trainers, or which nutritionists, can see their data. */
abstract class MyProvidersController extends Controller
{
    /** trainer | nutritionist */
    protected string $provider;

    /** What the provider calls the athlete: Trainee | Client */
    protected string $athleteWord;

    /** What is shared, as in "see their ...". */
    protected string $shared;

    /** The provider's list of athletes. */
    protected string $listUrl;

    abstract protected function providers(Athlete $athlete): BelongsToMany;

    public function index(Request $request): JsonResponse
    {
        $providers = $this->providers($request->user()->athlete)
            ->wherePivotIn('status', ['pending', 'active'])
            ->with('user')
            ->get()
            ->sortBy(fn (Trainer|Nutritionist $p) => ($p->pivot->status === 'pending' ? '0' : '1').$p->user?->name);

        return response()->json(['data' => $providers->map(fn (Trainer|Nutritionist $p) => [
            'id' => $p->getKey(),
            'name' => $p->user?->name,
            'photo_url' => $p->user?->photoUrl(),
            'specialty' => $p->specialtyLabel(),
            'verified' => $p->isApproved(),
            'status' => $p->pivot->status,
            'since' => $p->pivot->start_date,
        ])->values()]);
    }

    public function accept(Request $request, string $id): JsonResponse
    {
        $athlete = $request->user()->athlete;
        $provider = $this->providers($athlete)->wherePivot('status', 'pending')->findOrFail($id);

        $this->providers($athlete)->updateExistingPivot($provider->getKey(), [
            'status' => 'active',
            'start_date' => now(config('fitsync.timezone'))->toDateString(),
        ]);
        Notifier::send($provider->user_id, "{$this->athleteWord} request accepted", "{$request->user()->name} accepted. You can now see their {$this->shared}.", 'plan', "{$this->listUrl}/{$athlete->athlete_id}");

        return response()->json(['message' => "Accepted. This {$this->provider} can now see your {$this->shared}."]);
    }

    /** Declines a request, or stops sharing with a current provider. */
    public function destroy(Request $request, string $id): JsonResponse
    {
        $athlete = $request->user()->athlete;
        $provider = $this->providers($athlete)->wherePivotIn('status', ['pending', 'active'])->findOrFail($id);
        $pending = $provider->pivot->status === 'pending';

        $this->providers($athlete)->updateExistingPivot($provider->getKey(), ['status' => $pending ? 'declined' : 'ended']);

        // A declined provider only knows the email they typed, so the name stays out of it.
        $pending
            ? Notifier::send($provider->user_id, "{$this->athleteWord} request declined", "{$request->user()->email} did not accept your request.", 'plan', $this->listUrl)
            : Notifier::send($provider->user_id, "{$this->athleteWord} stopped sharing", "{$request->user()->name} no longer shares their {$this->shared} with you.", 'plan', $this->listUrl);

        return response()->json(['message' => $pending ? 'Request declined.' : "This {$this->provider} can no longer see your {$this->shared}."]);
    }
}
