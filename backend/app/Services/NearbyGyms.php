<?php

namespace App\Services;

use App\Models\Gym;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * "Gyms near me": combines gyms registered on FitSync (bookable) with real
 * gyms from OpenStreetMap, sorted by distance from the user.
 *
 * OpenStreetMap is searched with Nominatim (fast, up to 40 results) and, when
 * that fails, with the Overpass API. Both are free and need no key. The user's position
 * is rounded to about 100 m before it leaves the server and is never stored.
 */
class NearbyGyms
{
    /** Two gyms closer than this with the same name are the same place. */
    private const SAME_PLACE_METERS = 300;

    /**
     * @return array{gyms: Collection, external_ok: bool}
     */
    public function find(float $lat, float $lng, float $radiusKm): array
    {
        $fitsync = $this->fitsyncGyms($lat, $lng, $radiusKm);

        $osm = $this->openStreetMapGyms($lat, $lng, $radiusKm);
        $externalOk = $osm !== null;

        $osm = collect($osm ?? [])
            ->map(fn (array $g) => $g + ['distance_km' => $this->distanceKm($lat, $lng, $g['latitude'], $g['longitude'])])
            ->filter(fn (array $g) => $g['distance_km'] <= $radiusKm)
            // Skip OSM entries for gyms that are already on FitSync.
            ->reject(fn (array $g) => $fitsync->contains(fn (array $f) => $this->samePlace($f, $g)));

        $gyms = $fitsync->concat($osm)
            ->sortBy('distance_km')
            ->values()
            ->map(fn (array $g) => ['distance_km' => round($g['distance_km'], 2)] + $g);

        return ['gyms' => $gyms, 'external_ok' => $externalOk];
    }

    private function fitsyncGyms(float $lat, float $lng, float $radiusKm): Collection
    {
        return Gym::where('is_active', true)
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->with('owner')
            ->withAvg('reviews', 'rating')
            ->withCount('reviews')
            ->get()
            ->map(fn (Gym $gym) => [
                'source' => 'fitsync',
                'id' => 'fitsync-'.$gym->gym_id,
                'gym_id' => $gym->gym_id,
                'name' => $gym->name,
                'name_ar' => null,
                'latitude' => (float) $gym->latitude,
                'longitude' => (float) $gym->longitude,
                'address' => $gym->location,
                'phone' => null,
                'website' => null,
                'opening_hours' => $gym->opening_hours,
                'monthly_price' => (float) $gym->monthly_price,
                'rating' => $gym->reviews_avg_rating === null ? null : round((float) $gym->reviews_avg_rating, 1),
                'reviews_count' => (int) $gym->reviews_count,
                'distance_km' => $this->distanceKm($lat, $lng, (float) $gym->latitude, (float) $gym->longitude),
            ])
            ->filter(fn (array $g) => $g['distance_km'] <= $radiusKm)
            ->values();
    }

    /**
     * Real gyms from OpenStreetMap, or null when the service could not be reached.
     */
    private function openStreetMapGyms(float $lat, float $lng, float $radiusKm): ?array
    {
        // ~100 m precision: enough to find gyms, without sending an exact position.
        $lat = round($lat, 3);
        $lng = round($lng, 3);
        $meters = (int) round($radiusKm * 1000);
        $key = "osm-gyms:{$lat}:{$lng}:{$meters}";

        if (($cached = Cache::get($key)) !== null) {
            return $cached;
        }

        $elements = $this->askNominatim($lat, $lng, $radiusKm) ?? $this->askOverpass($lat, $lng, $meters);
        if ($elements === null) {
            return null;
        }

        $gyms = collect($elements)
            ->map(fn (array $el) => $this->fromOsmElement($el))
            ->filter()
            ->unique('id')
            ->values()
            ->all();

        Cache::put($key, $gyms, now()->addMinutes(config('fitsync.places.cache_minutes', 360)));

        return $gyms;
    }

    /**
     * Nominatim search for fitness centres inside the square around the circle.
     * Results are turned into the same shape as Overpass elements.
     */
    private function askNominatim(float $lat, float $lng, float $radiusKm): ?array
    {
        $dLat = $radiusKm / 111.32;
        $dLng = $radiusKm / (111.32 * max(0.01, cos(deg2rad($lat))));

        try {
            $response = Http::withHeaders(['User-Agent' => 'FitSync/1.0 (gym finder)'])
                ->timeout(config('fitsync.places.timeout_seconds', 8))
                ->get(config('fitsync.places.nominatim_url'), [
                    'q' => '[leisure=fitness_centre]',
                    'format' => 'jsonv2',
                    'viewbox' => implode(',', [$lng - $dLng, $lat + $dLat, $lng + $dLng, $lat - $dLat]),
                    'bounded' => 1,
                    'limit' => 40,
                    'extratags' => 1,
                    'namedetails' => 1,
                    'addressdetails' => 1,
                ]);

            $places = $response->successful() ? $response->json() : null;
            if (! is_array($places) || ! array_is_list($places)) {
                Log::warning('Nominatim unavailable', ['status' => $response->status()]);

                return null;
            }
        } catch (Throwable $e) {
            Log::warning('Nominatim unavailable', ['error' => $e->getMessage()]);

            return null;
        }

        return array_map(function (array $p) {
            $address = $p['address'] ?? [];

            return [
                'type' => $p['osm_type'] ?? null,
                'id' => $p['osm_id'] ?? null,
                'lat' => isset($p['lat']) ? (float) $p['lat'] : null,
                'lon' => isset($p['lon']) ? (float) $p['lon'] : null,
                'tags' => array_filter(($p['namedetails'] ?? []) + ($p['extratags'] ?? []) + [
                    'name' => $p['name'] ?? null,
                    'addr:street' => $address['road'] ?? null,
                    'addr:housenumber' => $address['house_number'] ?? null,
                    'addr:suburb' => $address['suburb'] ?? $address['neighbourhood'] ?? null,
                    'addr:city' => $address['city'] ?? $address['town'] ?? $address['village'] ?? null,
                ], fn ($v) => $v !== null && $v !== ''),
            ];
        }, $places);
    }

    /**
     * Tries each configured Overpass server until one answers with JSON.
     */
    private function askOverpass(float $lat, float $lng, int $meters): ?array
    {
        $around = "(around:{$meters},{$lat},{$lng})";
        $query = '[out:json][timeout:10];('
            ."nwr[\"leisure\"=\"fitness_centre\"]{$around};"
            ."nwr[\"amenity\"=\"gym\"]{$around};"
            ."nwr[\"leisure\"=\"sports_centre\"][\"sport\"~\"fitness|bodybuilding|weightlifting|crossfit\"]{$around};"
            .');out center tags 150;';

        foreach (config('fitsync.places.overpass_urls', []) as $url) {
            try {
                $response = Http::asForm()
                    ->withHeaders(['User-Agent' => 'FitSync/1.0 (gym finder)'])
                    ->timeout(config('fitsync.places.timeout_seconds', 8))
                    ->post($url, ['data' => $query]);

                // Busy servers answer 429/50x, or 200 with an HTML error page.
                if ($response->successful() && is_array($response->json('elements'))) {
                    return $response->json('elements');
                }

                Log::warning('Overpass server unavailable', ['url' => $url, 'status' => $response->status()]);
            } catch (Throwable $e) {
                Log::warning('Overpass server unavailable', ['url' => $url, 'error' => $e->getMessage()]);
            }
        }

        return null;
    }

    private function fromOsmElement(array $el): ?array
    {
        $lat = $el['lat'] ?? $el['center']['lat'] ?? null;
        $lng = $el['lon'] ?? $el['center']['lon'] ?? null;
        if ($lat === null || $lng === null || ! isset($el['type'], $el['id'])) {
            return null;
        }

        $tags = $el['tags'] ?? [];
        $address = collect([
            trim(($tags['addr:street'] ?? '').' '.($tags['addr:housenumber'] ?? '')),
            $tags['addr:suburb'] ?? $tags['addr:neighbourhood'] ?? null,
            $tags['addr:city'] ?? null,
        ])->filter()->implode(', ');

        return [
            'source' => 'osm',
            'id' => "osm-{$el['type']}-{$el['id']}",
            'gym_id' => null,
            'name' => $tags['name:en'] ?? $tags['name'] ?? null,
            'name_ar' => $tags['name:ar'] ?? (isset($tags['name']) && preg_match('/\p{Arabic}/u', $tags['name']) ? $tags['name'] : null),
            'latitude' => (float) $lat,
            'longitude' => (float) $lng,
            'address' => $address !== '' ? $address : null,
            'phone' => $tags['phone'] ?? $tags['contact:phone'] ?? null,
            'website' => $this->safeUrl($tags['website'] ?? $tags['contact:website'] ?? $tags['contact:instagram'] ?? $tags['contact:facebook'] ?? null),
            'opening_hours' => $tags['opening_hours'] ?? null,
            'monthly_price' => null,
            'rating' => null,
            'reviews_count' => 0,
        ];
    }

    /** Only http(s) links are passed to the browser. */
    private function safeUrl(?string $url): ?string
    {
        if (! $url) {
            return null;
        }
        if (! preg_match('#^https?://#i', $url)) {
            $url = 'https://'.ltrim($url, '/');
        }

        return filter_var($url, FILTER_VALIDATE_URL) ? $url : null;
    }

    private function samePlace(array $fitsync, array $osm): bool
    {
        $close = $this->distanceKm($fitsync['latitude'], $fitsync['longitude'], $osm['latitude'], $osm['longitude']) * 1000 <= self::SAME_PLACE_METERS;
        $normalize = fn (?string $name) => preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower((string) $name));

        return $close && $normalize($fitsync['name']) !== ''
            && in_array($normalize($fitsync['name']), [$normalize($osm['name']), $normalize($osm['name_ar'])], true);
    }

    /** Great-circle distance (haversine). */
    public function distanceKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $r = 6371.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 2 * $r * asin(min(1.0, sqrt($a)));
    }
}
