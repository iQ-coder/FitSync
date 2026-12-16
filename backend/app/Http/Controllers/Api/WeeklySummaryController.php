<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\WeeklySummary;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WeeklySummaryController extends Controller
{
    /** GET /api/weekly-summary?date=2026-12-16 : the week with that day (default: this week). */
    public function __invoke(Request $request, WeeklySummary $summary): JsonResponse
    {
        $tz = config('fitsync.timezone');
        $today = CarbonImmutable::now($tz);
        $data = $request->validate(['date' => ['sometimes', 'date_format:Y-m-d', 'after:2000-01-01', 'before_or_equal:'.$today->toDateString()]]);
        $day = isset($data['date']) ? CarbonImmutable::createFromFormat('!Y-m-d', $data['date'], $tz) : $today;

        return response()->json(['data' => $summary->for($request->user()->athlete, $day)]);
    }
}
