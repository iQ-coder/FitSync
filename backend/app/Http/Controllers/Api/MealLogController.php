<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\MealDayRequest;
use App\Http\Requests\SaveMealLogRequest;
use App\Models\Athlete;
use App\Models\Food;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class MealLogController extends Controller
{
    /** The signed-in athlete (routes are restricted to active athletes). */
    private function athlete(Request $request): Athlete
    {
        $athlete = $request->user()?->athlete;
        abort_unless($athlete, 403, 'Only athletes can track meals.');

        return $athlete;
    }

    private function withNutrition(array $data, Food $food, float $grams): array
    {
        return array_merge($data, [
            'food_id' => $food->food_id,
            'name' => $food->name,
        ], $food->nutritionFor($grams));
    }

    private function dayBounds(string $date): array
    {
        $start = CarbonImmutable::createFromFormat(
            '!Y-m-d',
            $date,
            config('meal_tracking.timezone')
        );

        return [
            $start->utc(),
            $start->addDay()->utc(),
        ];
    }

    private function dayQuery(Athlete $athlete, string $date)
    {
        [$start, $end] = $this->dayBounds($date);

        return $athlete->mealLogs()
            ->where('consumed_at', '>=', $start)
            ->where('consumed_at', '<', $end);
    }

    public function index(MealDayRequest $request)
    {
        $athlete = $this->athlete($request);
        $date = $request->validated('date');

        return response()->json([
            'date' => $date,
            'timezone' => config('meal_tracking.timezone'),
            'data' => $this->dayQuery($athlete, $date)
                ->orderBy('consumed_at')
                ->get(),
        ]);
    }

    public function store(SaveMealLogRequest $request)
    {
        $athlete = $this->athlete($request);
        $data = $request->validated();

        $food = FoodController::resolveFood($data);
        $grams = FoodController::resolveGrams($data, $food);
        $data = $this->withNutrition($data, $food, $grams);
        $data['serving'] = !empty($data['serving']) ? $data['serving'] : null;

        $data['consumed_at'] = CarbonImmutable::parse(
            $data['consumed_at']
        )->utc();

        $log = $athlete->mealLogs()->create($data);

        return response()->json([
            'message' => 'Meal logged.',
            'data' => $log,
        ], 201);
    }

    public function update(SaveMealLogRequest $request, string $id)
    {
        $athlete = $this->athlete($request);

        $log = $athlete->mealLogs()
            ->where('meal_log_id', $id)
            ->firstOrFail();

        $data = $request->validated();

        $changesFood = !empty($data['food_id']) || isset($data['name']);
        $changesAmount = isset($data['grams']) || !empty($data['serving']);

        if ($changesFood || $changesAmount) {
            $food = $changesFood
                ? FoodController::resolveFood($data)
                : $log->food;

            if (!$food) {
                throw ValidationException::withMessages([
                    'name' => ['This log is an old entry; send the food name too.'],
                ]);
            }

            if ($changesAmount) {
                $grams = FoodController::resolveGrams($data, $food);
            } elseif ($log->grams !== null) {
                $grams = (float) $log->grams;
            } else {
                throw ValidationException::withMessages([
                    'serving' => ['This log is an old entry; send the serving size too.'],
                ]);
            }

            $data = $this->withNutrition($data, $food, $grams);

            // The old serving text may describe another food/amount; the UI falls back to grams
            $data['serving'] = !empty($data['serving']) ? $data['serving'] : null;
        }

        if (array_key_exists('consumed_at', $data)) {
            $data['consumed_at'] = CarbonImmutable::parse(
                $data['consumed_at']
            )->utc();
        }

        $log->update($data);

        return response()->json([
            'message' => 'Meal log updated.',
            'data' => $log->fresh(),
        ]);
    }

    public function destroy(Request $request, string $id)
    {
        $athlete = $this->athlete($request);

        $log = $athlete->mealLogs()
            ->where('meal_log_id', $id)
            ->firstOrFail();

        $log->delete();

        return response()->noContent();
    }

    public function summary(MealDayRequest $request)
    {
        $athlete = $this->athlete($request);
        $date = $request->validated('date');

        $totals = $this->dayQuery($athlete, $date)
            ->selectRaw(
                'COUNT(*) AS meals_count,
                 COALESCE(SUM(calories), 0) AS total_calories,
                 COALESCE(SUM(protein_g), 0) AS total_protein,
                 COALESCE(SUM(carbs_g), 0) AS total_carbs,
                 COALESCE(SUM(fat_g), 0) AS total_fat'
            )
            ->first();

        $plans = $athlete->nutritionPlans()
            ->where('is_active', true)
            ->whereDate('start_date', '<=', $date)
            ->whereDate('end_date', '>=', $date)
            ->get();

        if ($plans->count() > 1) {
            return response()->json([
                'message' => 'Overlapping nutrition plans found; a single daily target is required.',
            ], 409);
        }

        $target = $plans->first()?->daily_calories_target;

        $target = $target === null ? null : (float) $target;
        $total = (float) $totals->total_calories;

        return response()->json([
            'date' => $date,
            'timezone' => config('meal_tracking.timezone'),
            'logged_meals_count' => (int) $totals->meals_count,
            'logged_calories' => $total,
            'logged_protein_g' => round((float) $totals->total_protein, 2),
            'logged_carbs_g' => round((float) $totals->total_carbs, 2),
            'logged_fat_g' => round((float) $totals->total_fat, 2),
            'target_calories' => $target,
            'target_macros' => $plans->first()?->macros_target,
            'remaining_calories' => $target === null
                ? null
                : round(max($target - $total, 0), 2),
            'excess_calories' => $target === null
                ? null
                : round(max($total - $target, 0), 2),
        ]);
    }

    public function plannedMeals(MealDayRequest $request)
    {
        $athlete = $this->athlete($request);
        $date = $request->validated('date');

        return response()->json([
            'data' => $athlete->nutritionPlans()
                ->with('meals')
                ->where('is_active', true)
                ->whereDate('start_date', '<=', $date)
                ->whereDate('end_date', '>=', $date)
                ->get(),
        ]);
    }

    public function nutritionistIndex(
        MealDayRequest $request,
        string $athleteId
    ) {
        abort_unless(
            $request->user()->role === 'nutritionist',
            403
        );

        $nutritionist = $request->user()->nutritionist;

        abort_unless($nutritionist, 403);

        $athlete = Athlete::findOrFail($athleteId);
        $date = $request->validated('date');

        $today = CarbonImmutable::now(
            config('meal_tracking.timezone')
        )->toDateString();

        $hasActivePlan = $nutritionist->nutritionPlans()
            ->where('athlete_id', $athlete->athlete_id)
            ->where('is_active', true)
            ->whereDate('start_date', '<=', $today)
            ->whereDate('end_date', '>=', $today)
            ->whereDate('start_date', '<=', $date)
            ->whereDate('end_date', '>=', $date)
            ->exists();

        // Clients linked to this nutritionist (through a booking or added by email).
        $isClient = $nutritionist->athletes()
            ->where('athletes.athlete_id', $athlete->athlete_id)
            ->wherePivot('status', 'active')
            ->exists();

        $allowed = $hasActivePlan || $isClient;

        abort_unless($allowed, 403);

        return response()->json([
            'athlete_id' => $athlete->athlete_id,
            'date' => $date,
            'data' => $this->dayQuery($athlete, $date)
                ->orderBy('consumed_at')
                ->get(),
        ]);
    }
}