<?php

namespace Tests\Feature;

use App\Models\Food;
use Database\Seeders\FoodSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class FoodBrandTest extends TestCase
{
    use RefreshDatabase;

    public function test_syrian_brand_products_are_seeded_with_their_brand(): void
    {
        $this->seed(FoodSeeder::class);

        $this->assertSame('New Park', Food::findByName('New Park Labneh')->brand);
        $this->assertSame('Hawa Al Sham', Food::findByName('Hawa Al Sham Cream Cheese')->brand);
        // Items that were already in the catalog keep their name and gain the brand.
        $this->assertSame('Hawa Al Sham', Food::findByName('Hawa Alsham Low Sugar')->brand);
        $this->assertNull(Food::findByName('Chicken Breast')->brand);

        // Running the seeder again updates rows instead of duplicating them.
        $count = Food::count();
        $this->seed(FoodSeeder::class);
        $this->assertSame($count, Food::count());
    }

    public function test_search_matches_brand_and_units_work(): void
    {
        $this->seed(FoodSeeder::class);
        Sanctum::actingAs($this->makeAthleteUser());

        $names = collect($this->getJson('/api/foods?q=new park')->assertOk()->json('data'));
        $this->assertNotEmpty($names);
        $this->assertTrue($names->every(fn ($food) => $food['brand'] === 'New Park'));

        $hawa = collect($this->getJson('/api/foods?q=hawa')->json('data'))->pluck('name');
        $this->assertContains('Hawa Al Sham Full Fat Milk', $hawa);
        $this->assertContains('Hawa Alsham Yogartt', $hawa);

        // "1 glass" of milk = 250 g -> 61 kcal per 100 g x 2.5
        $this->postJson('/api/foods/calculate', ['name' => 'New Park Full Fat Milk', 'serving' => '1 glass'])
            ->assertOk()
            ->assertJsonPath('nutrition.grams', 250)
            ->assertJsonPath('nutrition.calories', 152.5);
    }
}
