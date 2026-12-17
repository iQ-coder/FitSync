<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RoutesTest extends TestCase
{
    use RefreshDatabase;

    /** A second route with the same address silently replaces the first one. */
    public function test_no_address_is_used_twice(): void
    {
        // Count what the file registers, including duplicates, without Laravel's overwriting.
        $router = new class(app('events'), app()) extends \Illuminate\Routing\Router
        {
            public array $seen = [];

            public function addRoute($methods, $uri, $action)
            {
                $route = parent::addRoute($methods, $uri, $action);
                $this->seen[] = implode('|', $route->methods()).' '.$route->uri();

                return $route;
            }
        };
        $original = app('router');
        app()->instance('router', $router);
        \Illuminate\Support\Facades\Route::swap($router);
        require base_path('routes/api.php');
        \Illuminate\Support\Facades\Route::swap($original);
        app()->instance('router', $original);

        $this->assertGreaterThan(100, count($router->seen));
        $this->assertSame([], array_keys(array_filter(array_count_values($router->seen), fn ($n) => $n > 1)));
    }

    public function test_athlete_sees_their_own_check_ins(): void
    {
        Sanctum::actingAs($this->makeAthleteUser());
        $this->getJson('/api/attendance')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/session-attendance')->assertForbidden();
    }
}
