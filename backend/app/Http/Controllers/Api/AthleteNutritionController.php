<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\NutritionPlan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** FR 5: the athlete's nutrition plans with meals and supplement doses. */
class AthleteNutritionController extends Controller
{
    public function plans(Request $request): JsonResponse
    {
        $plans = $request->user()->athlete->nutritionPlans()
            ->with(['meals', 'supplements', 'nutritionist.user', 'athlete.user'])
            ->latest('start_date')
            ->get();

        return response()->json([
            'data' => $plans->map(fn (NutritionPlan $p) => NutritionistController::planArray($p))->values(),
        ]);
    }
}
