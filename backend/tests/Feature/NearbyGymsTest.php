<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class NearbyGymsTest extends TestCase
{
    use RefreshDatabase;

    // Damascus, Umayyad Square
    private const LAT = 33.5138;

    private const LNG = 36.2765;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'fitsync.places.nominatim_url' => 'https://nominatim.test/search',
            'fitsync.places.overpass_urls' => ['https://overpass-api.de/api/interpreter'],
        ]);
        Http::preventStrayRequests();
    }

    /** Nominatim is down, Overpass answers with these elements. */
    private function overpass(array $elements): void
    {
        Http::fake([
            'nominatim.test/*' => Http::response('down', 503),
            'overpass-api.de/*' => Http::response(['elements' => $elements]),
        ]);
    }

    private function registerGym(string $name, ?float $lat, ?float $lng): int
    {
        Sanctum::actingAs($this->makeUser('gym_owner'));

        return $this->postJson('/api/owner/gyms', array_filter([
            'name' => $name,
            'location' => 'Damascus',
            'latitude' => $lat,
            'longitude' => $lng,
            'capacity' => 50,
            'session_price' => 10000,
            'monthly_price' => 100000,
        ], fn ($v) => $v !== null))->assertCreated()->json('data.gym_id');
    }

    public function test_combines_fitsync_and_openstreetmap_gyms_by_distance(): void
    {
        $nearId = $this->registerGym('Iron Gate Gym', 33.5150, 36.2770);      // ~0.15 km
        $this->registerGym('Far Away Gym', 34.7300, 36.7100);                 // Homs, ~140 km
        $this->registerGym('No Pin Gym', null, null);                         // no coordinates

        $this->overpass([
            // A real gym ~1.1 km away (node), with Arabic name and contact tags.
            ['type' => 'node', 'id' => 11, 'lat' => 33.5240, 'lon' => 36.2780, 'tags' => [
                'leisure' => 'fitness_centre', 'name' => 'نادي الأبطال', 'name:en' => 'Champions Club',
                'phone' => '+963 11 111 1111', 'website' => 'champions.example', 'addr:city' => 'Damascus',
            ]],
            // A building (way) ~0.5 km away: position comes from "center".
            ['type' => 'way', 'id' => 22, 'center' => ['lat' => 33.5180, 'lon' => 36.2790], 'tags' => ['leisure' => 'fitness_centre', 'name' => 'Body Zone']],
            // The same place as the FitSync gym: must not be listed twice.
            ['type' => 'node', 'id' => 33, 'lat' => 33.5151, 'lon' => 36.2771, 'tags' => ['leisure' => 'fitness_centre', 'name' => 'Iron Gate GYM']],
            // Bad element without a position is ignored.
            ['type' => 'node', 'id' => 44, 'tags' => ['name' => 'Ghost']],
        ]);

        $res = $this->getJson('/api/gyms/nearby?lat='.self::LAT.'&lng='.self::LNG.'&radius_km=5')
            ->assertOk()
            ->assertJsonPath('external_ok', true);

        $gyms = collect($res->json('data'));
        $this->assertSame(['Iron Gate Gym', 'Body Zone', 'Champions Club'], $gyms->pluck('name')->all());

        $this->assertSame('fitsync', $gyms[0]['source']);
        $this->assertSame($nearId, $gyms[0]['gym_id']);
        $this->assertSame('osm', $gyms[2]['source']);
        $this->assertSame('نادي الأبطال', $gyms[2]['name_ar']);
        $this->assertSame('https://champions.example', $gyms[2]['website']);
        $this->assertEqualsWithDelta(1.15, $gyms[2]['distance_km'], 0.1);

        // The position sent to OpenStreetMap is rounded (~100 m).
        Http::assertSent(fn (HttpRequest $r) => str_contains((string) ($r->data()['data'] ?? ''), 'around:5000,33.514,36.277'));
    }

    public function test_nominatim_is_the_main_source(): void
    {
        Http::fake(['nominatim.test/*' => Http::response([
            [
                'osm_type' => 'node', 'osm_id' => 99, 'lat' => '33.5200', 'lon' => '36.2800', 'name' => 'Rock Gym',
                'namedetails' => ['name' => 'Rock Gym', 'name:ar' => 'روك جيم'],
                'extratags' => ['opening_hours' => 'Sa-Th 08:00-23:00', 'phone' => '+963 11 222 2222'],
                'address' => ['road' => 'Baghdad Street', 'city' => 'Damascus'],
            ],
            // Outside the 5 km circle (the search box is a square): dropped.
            ['osm_type' => 'node', 'osm_id' => 98, 'lat' => '33.5560', 'lon' => '36.3200', 'name' => 'Corner Gym'],
        ])]);

        $gym = $this->getJson('/api/gyms/nearby?lat='.self::LAT.'&lng='.self::LNG.'&radius_km=5')
            ->assertOk()
            ->assertJsonPath('external_ok', true)
            ->assertJsonCount(1, 'data')
            ->json('data.0');

        $this->assertSame('osm-node-99', $gym['id']);
        $this->assertSame('روك جيم', $gym['name_ar']);
        $this->assertSame('Baghdad Street, Damascus', $gym['address']);
        $this->assertSame('Sa-Th 08:00-23:00', $gym['opening_hours']);

        // Only Nominatim was asked, with a bounded box around the rounded position.
        Http::assertSentCount(1);
        Http::assertSent(fn (HttpRequest $r) => (string) $r['bounded'] === '1'
            && $r['q'] === '[leisure=fitness_centre]'
            && str_contains($r->url(), 'nominatim.test'));
    }

    public function test_busy_server_falls_back_to_the_next_one(): void
    {
        config(['fitsync.places.overpass_urls' => ['https://overpass-api.de/api/interpreter', 'https://mirror.example/api/interpreter']]);
        Http::fake([
            'nominatim.test/*' => Http::response('down', 503),
            // Busy servers sometimes answer 200 with an HTML error page.
            'overpass-api.de/*' => Http::response('<html>at capacity</html>', 200, ['Content-Type' => 'text/html']),
            'mirror.example/*' => Http::response(['elements' => [['type' => 'node', 'id' => 7, 'lat' => 33.5140, 'lon' => 36.2770, 'tags' => ['name' => 'Mirror Gym']]]]),
        ]);

        $this->getJson('/api/gyms/nearby?lat='.self::LAT.'&lng='.self::LNG)
            ->assertJsonPath('external_ok', true)
            ->assertJsonPath('data.0.name', 'Mirror Gym');
        Http::assertSentCount(3); // Nominatim, busy Overpass, mirror
    }

    public function test_results_are_cached_and_failures_fall_back_to_fitsync(): void
    {
        $this->registerGym('Iron Gate Gym', 33.5150, 36.2770);

        Http::fake(['nominatim.test/*' => Http::response('down', 503), 'overpass-api.de/*' => Http::sequence()
            ->push('busy', 504)
            ->push(['elements' => [['type' => 'node', 'id' => 5, 'lat' => 33.5160, 'lon' => 36.2760, 'tags' => ['name' => 'Gym 5']]]])]);

        $url = '/api/gyms/nearby?lat='.self::LAT.'&lng='.self::LNG;

        // OpenStreetMap is down: FitSync gyms are still listed.
        $this->getJson($url)->assertOk()->assertJsonPath('external_ok', false)->assertJsonCount(1, 'data');

        // The failure was not cached: the next call asks again, then the answer is cached.
        $this->getJson($url)->assertJsonPath('external_ok', true)->assertJsonCount(2, 'data');
        $this->getJson($url)->assertJsonCount(2, 'data');
        // Call 1: Nominatim + Overpass failed. Call 2: Nominatim failed, Overpass answered. Call 3: cache.
        Http::assertSentCount(4);
    }

    public function test_validation(): void
    {
        $this->getJson('/api/gyms/nearby')->assertStatus(422)->assertJsonValidationErrors(['lat', 'lng']);
        $this->getJson('/api/gyms/nearby?lat=100&lng=36')->assertJsonValidationErrors('lat');
        $this->getJson('/api/gyms/nearby?lat=33&lng=36&radius_km=500')->assertJsonValidationErrors('radius_km');

        // Owners must send both coordinates or neither.
        Sanctum::actingAs($this->makeUser('gym_owner'));
        $this->postJson('/api/owner/gyms', [
            'name' => 'Half pin', 'location' => 'Damascus', 'latitude' => 33.5,
            'capacity' => 10, 'session_price' => 0, 'monthly_price' => 0,
        ])->assertJsonValidationErrors('longitude');
    }
}
