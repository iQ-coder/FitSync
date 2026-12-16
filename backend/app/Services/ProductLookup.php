<?php

namespace App\Services;

use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Finds the real product behind a barcode in two free public databases:
 * Open Food Facts (worldwide, with pictures) and the US government's Dietary
 * Supplement Label Database (DSLD). Only the barcode is sent.
 */
class ProductLookup
{
    /**
     * @param  string  $barcode  8 or 13 digits
     * @return array|null|false the product, null when nobody knows it, false when the databases could not be reached
     */
    public function find(string $barcode): array|null|false
    {
        $key = "product-barcode:{$barcode}";
        if (is_array($cached = Cache::get($key))) {
            return $cached['product'];
        }

        // Both at the same time: on a slow connection one after the other takes too long.
        $answers = Http::pool(fn (Pool $pool) => [
            $this->prepare($pool->as('openFoodFacts'))->get(config('fitsync.products.open_food_facts_url')."/{$barcode}", [
                'fields' => 'product_name,brands,quantity,image_front_small_url,images,ingredients_text',
            ]),
            // Labels are stored with the spaces printed under the bars, e.g. "7 48927 02866 9".
            $this->prepare($pool->as('dsld'))->get(config('fitsync.products.dsld_url'), ['q' => '"'.$this->printed($barcode).'"', 'size' => 10]),
        ]);

        $failed = false;
        foreach ($answers as $source => $answer) {
            try {
                if ($answer instanceof Throwable) {
                    throw $answer;
                }
                if ($product = $this->{$source}($barcode, $answer)) {
                    Cache::put($key, ['product' => $product], now()->addDays(30));

                    return $product;
                }
            } catch (Throwable $e) {
                Log::info("Product lookup failed ({$source}): ".$e->getMessage());
                $failed = true;
            }
        }

        if ($failed) {
            return false;
        }
        Cache::put($key, ['product' => null], now()->addDay());

        return null;
    }

    /**
     * Nutrition per 100 g (or 100 ml) of a packaged food, from Open Food Facts.
     *
     * @return array|null|false food fields (calories null when the label data is missing), null when unknown, false when unreachable
     */
    public function food(string $barcode): array|null|false
    {
        try {
            $res = $this->prepare(Http::withHeaders([]))->get(config('fitsync.products.open_food_facts_url')."/{$barcode}", [
                'fields' => 'product_name,brands,nutriments,serving_quantity',
            ]);
            $p = $res->status() === 404 ? [] : ($res->throw()->json('product') ?? []);
        } catch (Throwable $e) {
            Log::info('Food lookup failed: '.$e->getMessage());

            return false;
        }

        if (! $name = $this->text($p['product_name'] ?? null, 110)) {
            return null;
        }

        $number = fn (string $key, float $max) => is_numeric($v = $p['nutriments'][$key] ?? null) && $v >= 0 && $v <= $max ? round((float) $v, 2) : null;
        $values = [
            'calories_per_100g' => $number('energy-kcal_100g', 900) ?? (($kj = $number('energy_100g', 3766)) === null ? null : round($kj / 4.184, 2)),
            'protein_per_100g' => $number('proteins_100g', 100),
            'carbs_per_100g' => $number('carbohydrates_100g', 100),
            'fat_per_100g' => $number('fat_100g', 100),
        ];
        // Anyone can edit that database: half-filled or impossible values are not used.
        if (in_array(null, $values, true) || $values['protein_per_100g'] + $values['carbs_per_100g'] + $values['fat_per_100g'] > 101) {
            $values = array_fill_keys(array_keys($values), null);
        }
        $serving = is_numeric($p['serving_quantity'] ?? null) ? (float) $p['serving_quantity'] : 0;

        return [
            'name' => $name,
            'brand' => $this->text(explode(',', (string) ($p['brands'] ?? ''))[0], 60),
            'serving_unit' => $serving > 0 && $serving <= 1000 ? 'serving' : null,
            'unit_grams' => $serving > 0 && $serving <= 1000 ? round($serving, 2) : null,
        ] + $values;
    }

    private function prepare($request)
    {
        $seconds = (int) config('fitsync.products.timeout_seconds');

        return $request->timeout($seconds)
            ->connectTimeout($seconds)
            ->withUserAgent('FitSync/1.0 (university project)')
            ->acceptJson();
    }

    private function printed(string $barcode): string
    {
        return match (true) {
            strlen($barcode) === 8 => substr($barcode, 0, 4).' '.substr($barcode, 4),
            $barcode[0] === '0' => preg_replace('/^0(\d)(\d{5})(\d{5})(\d)$/', '$1 $2 $3 $4', $barcode),
            default => preg_replace('/^(\d)(\d{6})(\d{6})$/', '$1 $2 $3', $barcode),
        };
    }

    private function openFoodFacts(string $barcode, Response $res): ?array
    {
        if ($res->status() === 404) {
            return null;
        }

        $p = $res->throw()->json('product');
        $name = $this->text($p['product_name'] ?? null, 200);
        if (! $name) {
            return null;
        }

        return [
            'name' => $name,
            'brand' => $this->text($p['brands'] ?? null, 120),
            'quantity' => $this->text($p['quantity'] ?? null, 60),
            'ingredients' => $this->text($p['ingredients_text'] ?? null, 600),
            'image_urls' => $this->pictures($barcode, $p),
            'off_market' => false,
            'source' => 'Open Food Facts',
            'source_url' => "https://world.openfoodfacts.org/product/{$barcode}",
        ];
    }

    /**
     * Front pictures to try in order. The main picture server is slow from some
     * countries, so the project's copy in Amazon's open-data programme comes first.
     */
    private function pictures(string $barcode, array $product): array
    {
        $url = (string) ($product['image_front_small_url'] ?? '');
        if (! str_starts_with($url, 'https://images.openfoodfacts.org/')) {
            return [];
        }

        $urls = [$url];
        $number = preg_match('/(front_[a-z]{2})\./', $url, $m) ? ($product['images'][$m[1]]['imgid'] ?? null) : null;
        if (ctype_digit((string) $number) && strlen($barcode) === 13) {
            $folder = preg_replace('/^(\d{3})(\d{3})(\d{3})(\d{4})$/', '$1/$2/$3/$4', $barcode);
            array_unshift($urls, config('fitsync.products.pictures_url')."/{$folder}/{$number}.400.jpg");
        }

        return $urls;
    }

    private function dsld(string $barcode, Response $res): ?array
    {
        $hits = $res->throw()->json('hits') ?? [];

        // One product can have several label versions: prefer one still sold, then the newest.
        $hit = collect($hits)->sortBy([
            fn ($a, $b) => ($a['_source']['offMarket'] ?? 0) <=> ($b['_source']['offMarket'] ?? 0),
            fn ($a, $b) => ($b['_source']['entryDate'] ?? '') <=> ($a['_source']['entryDate'] ?? ''),
        ])->first();
        $name = $this->text($hit['_source']['fullName'] ?? null, 200);
        if (! $name) {
            return null;
        }
        $p = $hit['_source'];

        return [
            'name' => $name,
            'brand' => $this->text($p['brandName'] ?? null, 120),
            'quantity' => $this->text($p['netContents'][0]['display'] ?? null, 60),
            'ingredients' => $this->text(collect($p['allIngredients'] ?? [])->pluck('name')->reject(fn ($n) => ! $n || $n === 'None')->unique()->implode(', '), 600),
            'image_urls' => [],
            'off_market' => (bool) ($p['offMarket'] ?? false),
            'source' => 'NIH DSLD',
            'source_url' => 'https://dsld.od.nih.gov/label/'.(int) ($hit['_id'] ?? 0),
        ];
    }

    private function text(mixed $value, int $max): ?string
    {
        $value = is_string($value) ? trim(preg_replace('/\s+/u', ' ', $value) ?? '') : '';

        return $value === '' ? null : mb_strimwidth($value, 0, $max, '…');
    }
}
