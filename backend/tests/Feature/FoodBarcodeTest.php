<?php

namespace Tests\Feature;

use App\Models\Food;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class FoodBarcodeTest extends TestCase
{
    use RefreshDatabase;

    private const NUTELLA = '3017620422003';

    private User $athlete;

    protected function setUp(): void
    {
        parent::setUp();
        Sanctum::actingAs($this->athlete = $this->makeAthleteUser());
    }

    private function fake(array|int $product): void
    {
        Http::fake(['world.openfoodfacts.org/*' => is_int($product) ? Http::response('', $product) : Http::response(['product' => $product])]);
    }

    private function scan(string $code = self::NUTELLA)
    {
        return $this->postJson('/api/foods/barcode', ['code' => $code]);
    }

    private function log(array $food)
    {
        return $this->postJson('/api/meal-logs', $food + ['meal_type' => 'snack', 'consumed_at' => now()->subMinute()->format('Y-m-d\TH:i:sP')]);
    }

    private function label(array $extra = []): array
    {
        return $extra + ['name' => 'Local Wafer', 'calories_per_100g' => 500, 'protein_per_100g' => 6, 'carbs_per_100g' => 60, 'fat_per_100g' => 25];
    }

    public function test_scanned_product_is_kept_and_can_be_logged(): void
    {
        Food::create(['name' => 'Nutella', 'calories_per_100g' => 1, 'protein_per_100g' => 0, 'carbs_per_100g' => 0, 'fat_per_100g' => 0]);
        $this->fake(['product_name' => 'Nutella', 'brands' => 'Ferrero, Nutella', 'serving_quantity' => '15',
            'nutriments' => ['energy-kcal_100g' => 539, 'proteins_100g' => 6.3, 'carbohydrates_100g' => 57.5, 'fat_100g' => 30.9]]);

        $food = $this->scan()->assertOk()->assertJsonPath('result', 'found')->assertJsonPath('food.brand', 'Ferrero')->json('food');
        $this->assertSame('Nutella ('.self::NUTELLA.')', $food['name']); // the name was taken
        $this->scan()->assertJsonPath('food.food_id', $food['food_id']);
        Http::assertSentCount(1);

        $this->log(['food_id' => $food['food_id'], 'serving' => '2 servings'])->assertCreated()->assertJsonPath('data.calories', '161.70');
        $this->log(['food_id' => $food['food_id'], 'serving' => '250ml'])->assertCreated()->assertJsonPath('data.grams', '250.00');
        $this->assertNotContains($food['name'], array_column($this->getJson('/api/foods')->json('data'), 'name')); // the picker stays short
    }

    public function test_kilojoules_are_converted_and_bad_data_is_refused(): void
    {
        $this->fake(['product_name' => 'Juice', 'nutriments' => ['energy_100g' => 418.4, 'proteins_100g' => 0, 'carbohydrates_100g' => 24, 'fat_100g' => 0]]);
        $this->scan()->assertJsonPath('food.calories_per_100g', '100.00')->assertJsonPath('food.serving_unit', null);

        $this->scan('3017620422004')->assertJsonValidationErrors('code');
    }

    public function test_missing_or_impossible_values_ask_for_the_label(): void
    {
        $this->fake(['product_name' => 'Mystery', 'nutriments' => ['energy-kcal_100g' => 400, 'proteins_100g' => 60, 'carbohydrates_100g' => 60, 'fat_100g' => 1]]);
        $this->scan()->assertOk()->assertJsonPath('result', 'incomplete')->assertJsonPath('food.name', 'Mystery');
        $this->assertSame(0, Food::count());
    }

    public function test_unknown_is_not_the_same_as_unreachable(): void
    {
        Http::fakeSequence()->push('', 503)->push('', 404);
        $this->scan()->assertJsonPath('result', 'unavailable');
        $this->scan()->assertJsonPath('result', 'unknown');
    }

    public function test_shop_own_numbers_are_never_looked_up(): void
    {
        $this->fake(['product_name' => 'Milk of another shop', 'nutriments' => ['energy-kcal_100g' => 56, 'proteins_100g' => 3, 'carbohydrates_100g' => 4, 'fat_100g' => 3]]);
        $this->scan('2000000000015')->assertJsonPath('result', 'unknown');
        Http::assertNothingSent();
    }

    public function test_food_from_a_label_belongs_to_one_athlete(): void
    {
        $food = $this->postJson('/api/foods/custom', $this->label(['barcode' => self::NUTELLA]))->assertCreated()->json('food');
        $this->postJson('/api/foods/custom', $this->label(['barcode' => self::NUTELLA, 'calories_per_100g' => 510]))->assertCreated()
            ->assertJsonPath('food.food_id', $food['food_id'])->assertJsonPath('food.name', 'Local Wafer'); // corrected, not doubled
        $this->scan()->assertJsonPath('food.calories_per_100g', '510.00');
        $this->assertContains('Local Wafer', array_column($this->getJson('/api/foods')->json('data'), 'name'));
        $this->postJson('/api/foods/custom', $this->label(['protein_per_100g' => 50]))->assertJsonValidationErrors('protein_per_100g');

        Sanctum::actingAs($this->makeAthleteUser());
        $this->fake(404);
        $this->scan()->assertJsonPath('result', 'unknown');
        $this->assertNotContains('Local Wafer', array_column($this->getJson('/api/foods')->json('data'), 'name'));
        $this->log(['food_id' => $food['food_id'], 'serving' => '50g'])->assertNotFound();
        $this->log(['name' => 'Local Wafer', 'serving' => '50g'])->assertStatus(422);
        $this->postJson('/api/foods/custom', $this->label())->assertCreated()->assertJsonPath('food.name', 'Local Wafer (2)');
    }
}
