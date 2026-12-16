<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Food;
use App\Services\ProductLookup;
use App\Support\Barcode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class FoodController extends Controller
{
    /**
     * Food catalog. No q = the whole catalog (for the food picker);
     * with q = search by name.
     * GET /api/foods?q=chicken
     */
    public function index(Request $request)
    {
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $q = trim($data['q'] ?? '');

        $athleteId = $request->user()->athlete?->athlete_id;

        // Scanned products are found by their barcode, not listed; foods the athlete typed in are.
        $foods = Food::query()
            ->where(fn ($query) => $query
                ->where(fn ($q) => $q->whereNull('barcode')->whereNull('created_by_athlete_id'))
                ->when($athleteId, fn ($q) => $q->orWhere('created_by_athlete_id', $athleteId)))
            ->when($q !== '', function ($query) use ($q) {
                $like = '%' . addcslashes($q, '%_\\') . '%';

                // Match the product name or its brand ("new park" lists all New Park items).
                $query->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('brand', 'like', $like));
            })
            ->orderBy('name')
            ->limit($q === '' ? 200 : 50)
            ->get();

        return response()->json(['data' => $foods]);
    }

    /**
     * Preview nutrition values before saving.
     * POST /api/foods/calculate  { "name": "...", "grams": 150 }
     */
        public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'calories_per_100g' => ['required', 'numeric', 'min:0'],
            'protein_per_100g' => ['required', 'numeric', 'min:0'],
            'carbs_per_100g' => ['required', 'numeric', 'min:0'],
            'fat_per_100g' => ['required', 'numeric', 'min:0'],
        ]);

        $name = trim($data['name']);

        $food = Food::where('name', $name)->first() ?: new Food();
        $food->forceFill(array_merge($data, ['name' => $name]))->save();

        return response()->json(['data' => $food], 201);
    }
    /**
     * A packaged food by its barcode: the athlete's own entry, then one found before, then Open Food Facts.
     * POST /api/foods/barcode { "code": "3017620422003" }
     */
    public function barcode(Request $request, ProductLookup $lookup): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:255']]);
        $code = Barcode::normalize($data['code']);
        if (! $code) {
            throw ValidationException::withMessages(['code' => ['This is not a valid product barcode. Scan it again or check the number.']]);
        }

        $known = Food::query()->availableTo($request->user()->athlete->athlete_id)->where('barcode', $code)
            ->orderByRaw('created_by_athlete_id IS NULL')->first();
        if ($known) {
            return response()->json(['result' => 'found', 'barcode' => $code, 'food' => $known]);
        }

        $product = Barcode::isShopOwn($code) ? null : $lookup->food($code);
        if (! $product) {
            return response()->json(['result' => $product === false ? 'unavailable' : 'unknown', 'barcode' => $code, 'food' => null]);
        }
        if ($product['calories_per_100g'] === null) {
            return response()->json(['result' => 'incomplete', 'barcode' => $code, 'food' => ['name' => $product['name'], 'brand' => $product['brand']]]);
        }

        $food = Food::create(['name' => Food::freeName($product['name'], $code), 'barcode' => $code] + $product);

        return response()->json(['result' => 'found', 'barcode' => $code, 'food' => $food]);
    }

    /** A food typed in from a package label. Only this athlete sees it. */
    public function storeCustom(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'barcode' => ['sometimes', 'nullable', 'string', 'max:20'],
            'calories_per_100g' => ['required', 'numeric', 'between:0,900'],
            'protein_per_100g' => ['required', 'numeric', 'between:0,100'],
            'carbs_per_100g' => ['required', 'numeric', 'between:0,100'],
            'fat_per_100g' => ['required', 'numeric', 'between:0,100'],
        ]);
        if ($data['protein_per_100g'] + $data['carbs_per_100g'] + $data['fat_per_100g'] > 101) {
            throw ValidationException::withMessages(['protein_per_100g' => ['Protein, carbs and fat cannot be more than 100 g together. Use the "per 100 g" column of the label.']]);
        }
        $code = isset($data['barcode']) ? Barcode::normalize($data['barcode']) : null;
        $athleteId = $request->user()->athlete->athlete_id;

        $food = $code ? Food::where('created_by_athlete_id', $athleteId)->where('barcode', $code)->first() : null;
        $food ??= new Food(['created_by_athlete_id' => $athleteId, 'barcode' => $code]);
        $sameName = $food->exists && mb_strtolower($food->name) === mb_strtolower(trim($data['name']));
        $food->fill(['name' => $sameName ? $food->name : Food::freeName($data['name'], $code), 'barcode' => $code] + $data)->save();

        return response()->json(['message' => 'Food saved.', 'food' => $food], 201);
    }

    public function calculate(Request $request)
    {
        $data = $request->validate([
            'food_id' => ['nullable', 'integer', 'exists:foods,food_id'],
            'name' => ['required_without:food_id', 'string', 'max:150'],
            // Either a free-text serving ("200g", "3 eggs") or plain grams
            'serving' => ['required_without:grams', 'nullable', 'string', 'max:100'],
            'grams' => ['required_without:serving', 'numeric', 'gt:0', 'max:10000'],
        ]);

        $food = self::resolveFood($data);

        return response()->json([
            'food' => [
                'food_id' => $food->food_id,
                'name' => $food->name,
                'emoji' => $food->emoji,
                'prep' => $food->prep,
            ],
            'nutrition' => $food->nutritionFor(self::resolveGrams($data, $food)),
        ]);
    }

    /**
     * Returns the food by food_id or name, or throws a 422 if not found.
     */
    public static function resolveFood(array $data): Food
    {
        if (!empty($data['food_id'])) {
            return Food::query()->availableTo(auth()->user()?->athlete?->athlete_id)->findOrFail($data['food_id']);
        }

        $food = Food::findByName($data['name'] ?? '');

        if (!$food) {
            throw ValidationException::withMessages([
                'name' => ['Food not found in the database. Pick one from /api/foods.'],
            ]);
        }

        return $food;
    }

    /**
     * Grams from the typed serving ("3 eggs") if present, otherwise the plain grams.
     */
    public static function resolveGrams(array $data, Food $food): float
    {
        if (isset($data['serving']) && trim($data['serving']) !== '') {
            return $food->gramsFromServing($data['serving']);
        }

        return (float) $data['grams'];
    }
}
