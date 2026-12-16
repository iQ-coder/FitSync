<?php

namespace Tests\Feature;

use App\Models\Distributor;
use App\Models\Supplement;
use App\Models\SupplementScan;
use App\Support\Barcode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SupplementBarcodeTest extends TestCase
{
    use RefreshDatabase;

    private const WHEY = '0748927028669';

    protected function setUp(): void
    {
        parent::setUp();
        Sanctum::actingAs($this->makeAthleteUser());
    }

    private function fake(array|int $off, array|int $dsld = ['hits' => []]): void
    {
        $answer = fn ($r) => is_int($r) ? Http::response('', $r) : Http::response($r);
        Http::fake(['world.openfoodfacts.org/*' => $answer($off), 'api.ods.od.nih.gov/*' => $answer($dsld)]);
    }

    private function scan(string $code)
    {
        return $this->postJson('/api/supplements/verify', ['code' => $code]);
    }

    public function test_barcode_check_digit(): void
    {
        $this->assertSame(self::WHEY, Barcode::normalize('7 48927 02866 9')); // UPC-A with printed spaces
        $this->assertSame('96385074', Barcode::normalize('96385074'));
        $this->assertNull(Barcode::normalize('748927028668'));
        $this->assertNull(Barcode::normalize('12345'));
        $this->scan('748927028668')->assertJsonValidationErrors('code');
    }

    public function test_identifies_a_real_product_without_calling_it_authentic(): void
    {
        $this->fake(['status' => 1, 'product' => ['product_name' => '100% Whey Gold Standard', 'brands' => 'Optimum Nutrition', 'quantity' => '5 LB',
            'image_front_small_url' => 'https://images.openfoodfacts.org/images/x/front_en.1.200.jpg', 'images' => ['front_en' => ['imgid' => '14']]]]);

        $res = $this->scan('748927028669')->assertOk()
            ->assertJsonPath('result', 'identified')
            ->assertJsonPath('product.name', '100% Whey Gold Standard')
            ->assertJsonPath('product.image_urls', ['https://openfoodfacts-images.s3.eu-west-3.amazonaws.com/data/074/892/702/8669/14.400.jpg', 'https://images.openfoodfacts.org/images/x/front_en.1.200.jpg'])
            ->assertJsonPath('sellers', []);
        $this->scan(self::WHEY)->assertJsonPath('result', 'identified');
        Http::assertSentCount(2); // both databases once; the second scan came from the cache

        // Nothing about the user is sent.
        Http::assertSent(fn ($r) => str_contains($r->url(), '/'.self::WHEY) && ! str_contains($r->url().json_encode($r->headers()), 'example.test'));
        $this->getJson('/api/supplements/scans')->assertJsonPath('data.0.product_name', '100% Whey Gold Standard');

        $url = '/api/supplements/scans/'.$res->json('scan_id');
        $ok = ['matches' => true, 'sealed' => true, 'batch' => true, 'expiry_date' => now()->addYear()->toDateString()];
        $this->patchJson($url, $ok)->assertOk()->assertExactJson(['result' => 'checks_passed', 'problems' => []]);
        $this->patchJson($url, ['sealed' => false, 'expiry_date' => '2020-01-01'] + $ok)
            ->assertExactJson(['result' => 'checks_failed', 'problems' => ['sealed', 'expired']]);
        $this->patchJson($url, ['expiry_date' => null] + $ok)->assertJsonPath('problems', ['no_expiry']);
        $this->patchJson($url, [])->assertJsonValidationErrors(['matches', 'sealed', 'batch', 'expiry_date']);

        Sanctum::actingAs($this->makeAthleteUser());
        $this->patchJson($url, $ok)->assertNotFound();
    }

    public function test_falls_back_to_the_us_label_database(): void
    {
        $label = fn (int $off, string $date, string $name) => ['_id' => '57', '_source' => ['fullName' => $name, 'brandName' => 'ON', 'offMarket' => $off, 'entryDate' => $date,
            'netContents' => [['display' => '5 lb']], 'allIngredients' => [['name' => 'Whey'], ['name' => 'None']]]];
        $this->fake(404, ['hits' => [$label(1, '2024-01-01', 'Old'), $label(0, '2019-01-01', 'Earlier'), $label(0, '2022-01-01', 'Current')]]);

        $this->scan(self::WHEY)->assertJsonPath('result', 'identified')
            ->assertJsonPath('product.name', 'Current')->assertJsonPath('product.ingredients', 'Whey')->assertJsonPath('product.source', 'NIH DSLD');
        Http::assertSent(fn ($r) => ($r->data()['q'] ?? '') === '"7 48927 02866 9"');
    }

    public function test_unknown_product_and_databases_down(): void
    {
        $this->fake(404);
        $this->scan(self::WHEY)->assertJsonPath('result', 'unknown')->assertJsonPath('product', null);
        $this->assertSame(1, SupplementScan::count());
    }

    public function test_databases_down_is_not_called_unknown(): void
    {
        $this->fake(503, 503);
        $this->scan(self::WHEY)->assertOk()->assertJsonPath('result', 'unavailable')->assertJsonPath('scan_id', null);
        $this->assertSame(0, SupplementScan::count());
    }

    public function test_registered_barcode_names_approved_distributors_only(): void
    {
        $this->fake(404);
        Sanctum::actingAs($this->makeUser('admin'));
        $ids = [];
        foreach (['Good' => 'approved', 'Bad' => 'rejected'] as $name => $status) {
            $ids[] = $this->postJson('/api/admin/supplements', [
                'distributor_id' => Distributor::create(['name' => $name, 'approval_status' => $status])->distributor_id,
                'name' => 'Local Whey', 'barcode' => '748927028669', 'expiry_date' => now()->addYear()->toDateString(),
            ])->assertCreated()->assertJsonPath('data.barcode', self::WHEY)->json('data.supplement_id');
        }
        $this->postJson('/api/admin/supplements', ['barcode' => '123'])->assertJsonValidationErrors('barcode');

        Sanctum::actingAs($this->makeAthleteUser());
        $this->scan(self::WHEY)->assertJsonPath('result', 'identified')->assertJsonPath('product.source', 'FitSync')->assertJsonPath('sellers', ['Good']);

        Sanctum::actingAs($this->makeUser('admin'));
        $this->putJson("/api/admin/supplements/{$ids[0]}", ['name' => 'X'])->assertJsonPath('data.barcode', self::WHEY);
        $this->putJson("/api/admin/supplements/{$ids[0]}", ['barcode' => null])->assertJsonPath('data.barcode', null);
    }
}
