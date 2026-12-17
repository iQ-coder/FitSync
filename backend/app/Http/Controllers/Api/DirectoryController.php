<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Athlete;
use App\Models\AvailabilitySlot;
use App\Models\Gym;
use App\Models\GymMembership;
use App\Models\Nutritionist;
use App\Models\Review;
use App\Models\Trainer;
use App\Services\NearbyGyms;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * FR 3: search gyms, trainers and nutritionists by location, rating and
 * specialty. Only verified providers and active gyms are listed.
 */
class DirectoryController extends Controller
{
    private function filters(Request $request): array
    {
        return $request->validate([
            'q' => ['sometimes', 'nullable', 'string', 'max:100'],
            'location' => ['sometimes', 'nullable', 'string', 'max:100'],
            'specialty' => ['sometimes', 'nullable', 'string', 'max:100'],
            'min_rating' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:5'],
            'max_price' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'sort' => ['sometimes', 'nullable', 'in:rating,price,experience'],
        ]);
    }

    public function trainers(Request $request): JsonResponse
    {
        return $this->providers($request, Trainer::query(), 'specialization');
    }

    public function nutritionists(Request $request): JsonResponse
    {
        return $this->providers($request, Nutritionist::query(), 'specialty');
    }

    private function providers(Request $request, Builder $query, string $specialtyColumn): JsonResponse
    {
        $f = $this->filters($request);

        $query->listed()
            ->with('user')
            ->withAvg('reviews', 'rating')
            ->withCount('reviews')
            ->when($f['q'] ?? null, fn ($q, $term) => $q->where(fn ($w) => $w
                ->whereHas('user', fn ($u) => $u->where('name', 'like', "%{$term}%"))
                ->orWhere($specialtyColumn, 'like', "%{$term}%")
                ->orWhere('bio', 'like', "%{$term}%")))
            ->when($f['location'] ?? null, fn ($q, $loc) => $q->where('location', 'like', "%{$loc}%"))
            ->when($f['specialty'] ?? null, fn ($q, $s) => $q->where($specialtyColumn, 'like', "%{$s}%"))
            ->when(isset($f['max_price']), fn ($q) => $q->where('session_price', '<=', $f['max_price']));

        $results = $query->get()
            ->filter(fn ($p) => ! isset($f['min_rating']) || (float) $p->reviews_avg_rating >= (float) $f['min_rating'])
            ->map(fn ($p) => $p->toDirectoryArray());

        $results = match ($f['sort'] ?? 'rating') {
            'price' => $results->sortBy('session_price'),
            'experience' => $results->sortByDesc('experience_years'),
            default => $results->sortByDesc(fn ($p) => [$p['rating'] ?? 0, $p['reviews_count']]),
        };

        return response()->json(['data' => $results->values()]);
    }

    public function gyms(Request $request): JsonResponse
    {
        $f = $this->filters($request);

        $gyms = Gym::where('is_active', true)
            ->with('owner')
            ->withAvg('reviews', 'rating')
            ->withCount('reviews')
            ->when($f['q'] ?? null, fn ($q, $term) => $q->where(fn ($w) => $w
                ->where('name', 'like', "%{$term}%")
                ->orWhere('description', 'like', "%{$term}%")))
            ->when($f['location'] ?? null, fn ($q, $loc) => $q->where('location', 'like', "%{$loc}%"))
            ->when(isset($f['max_price']), fn ($q) => $q->where('monthly_price', '<=', $f['max_price']))
            ->get()
            ->filter(fn (Gym $g) => ! isset($f['min_rating']) || (float) $g->reviews_avg_rating >= (float) $f['min_rating'])
            ->map(fn (Gym $g) => $g->toDirectoryArray());

        $gyms = ($f['sort'] ?? 'rating') === 'price'
            ? $gyms->sortBy('monthly_price')
            : $gyms->sortByDesc(fn ($g) => [$g['rating'] ?? 0, $g['reviews_count']]);

        return response()->json(['data' => $gyms->values()]);
    }

    /**
     * Gyms near a point: FitSync gyms plus real gyms from OpenStreetMap.
     * GET /api/gyms/nearby?lat=33.51&lng=36.28&radius_km=5
     */
    public function nearbyGyms(Request $request, NearbyGyms $nearby): JsonResponse
    {
        $max = config('fitsync.places.max_radius_km', 25);
        $data = $request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
            'radius_km' => ['nullable', 'numeric', 'min:0.5', "max:{$max}"],
        ]);

        $radius = (float) ($data['radius_km'] ?? 5);
        $result = $nearby->find((float) $data['lat'], (float) $data['lng'], $radius);

        return response()->json([
            'data' => $result['gyms'],
            'radius_km' => $radius,
            // false = OpenStreetMap could not be reached; only FitSync gyms are listed.
            'external_ok' => $result['external_ok'],
            'attribution' => 'Gym data © OpenStreetMap contributors',
        ]);
    }

    public function trainer(string $id): JsonResponse
    {
        $trainer = Trainer::listed()->with(['user', 'gyms'])->findOrFail($id);

        return response()->json(['data' => $this->profile($trainer, $trainer->slots(), $trainer->reviews()) + [
            'gyms' => $trainer->gyms->where('is_active', true)->map(fn (Gym $g) => [
                'gym_id' => $g->gym_id,
                'name' => $g->name,
                'location' => $g->location,
            ])->values(),
        ]]);
    }

    public function nutritionist(string $id): JsonResponse
    {
        $nutritionist = Nutritionist::listed()->with('user')->findOrFail($id);

        return response()->json(['data' => $this->profile($nutritionist, $nutritionist->slots(), $nutritionist->reviews())]);
    }

    public function gym(Request $request, string $id): JsonResponse
    {
        $gym = Gym::where('is_active', true)
            ->with(['owner', 'trainers' => fn ($q) => $q->listed()->with('user')])
            ->findOrFail($id);
        // The page is public; a signed-in athlete sees their own prices.
        $athlete = $request->user('sanctum')?->athlete?->load('memberships');
        $today = now(config('fitsync.timezone'))->toDateString();
        $tiers = $gym->vip_monthly_price === null ? ['standard'] : ['standard', 'vip'];

        return response()->json(['data' => $gym->toDirectoryArray() + [
            'trainers' => $gym->trainers->map(fn (Trainer $t) => $t->toDirectoryArray())->values(),
            'equipment_count' => $gym->equipment()->count(),
            'membership_options' => collect($tiers)->flatMap(fn ($tier) => collect(config('fitsync.membership_months'))
                ->map(fn ($months, $type) => [
                    'membership_type' => $type,
                    'tier' => $tier,
                    'months' => $months,
                    'price' => $gym->membershipPrice($type, $tier),
                ])->values())->values(),
            'my_membership' => $athlete?->memberships->where('gym_id', $gym->gym_id)
                ->filter(fn (GymMembership $m) => $m->isValidOn($today))
                ->sortByDesc(fn (GymMembership $m) => $m->tier === 'vip')->first()?->toApiArray(),
            'slots' => $this->upcomingSlots($gym->slots(), $athlete),
            'reviews' => $gym->reviews()->with('athlete.user')->latest()->limit(20)->get()
                ->map(fn (Review $r) => $r->toApiArray())->values(),
        ]]);
    }

    private function profile($provider, $slots, $reviews): array
    {
        return $provider->toDirectoryArray() + [
            'slots' => $this->upcomingSlots($slots),
            'reviews' => $reviews->with('athlete.user')->latest()->limit(20)->get()
                ->map(fn (Review $r) => $r->toApiArray())->values(),
        ];
    }

    private function upcomingSlots($relation, ?Athlete $athlete = null)
    {
        return $relation->where('status', 'open')
            ->where('start_time', '>', now())
            ->with(['trainer.user', 'nutritionist.user', 'gym', 'coach.user'])
            ->orderBy('start_time')
            ->limit(60)
            ->get()
            ->map(fn (AvailabilitySlot $s) => $s->toApiArray($athlete))
            ->values();
    }
}
