<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\WaterLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class WaterController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $data = $request->validate(['date' => ['required', 'date_format:Y-m-d']]);

        return $this->day($request, $data['date']);
    }

    /** Adds to the day instead of replacing it, so two devices never undo each other. */
    public function add(Request $request): JsonResponse
    {
        $data = $request->validate(['date' => $this->dateRules(), 'ml' => ['required', 'integer', 'between:1,2000']]);

        DB::transaction(function () use ($request, $data) {
            $log = $request->user()->athlete->waterLogs()->firstOrCreate(['date' => $data['date']]);
            $log = WaterLog::lockForUpdate()->find($log->water_log_id);
            $log->update(['ml' => min(WaterLog::MAX_ML, $log->ml + $data['ml'])]);
        });

        return $this->day($request, $data['date']);
    }

    public function reset(Request $request): JsonResponse
    {
        $data = $request->validate(['date' => $this->dateRules()]);
        $request->user()->athlete->waterLogs()->where('date', $data['date'])->delete();

        return $this->day($request, $data['date']);
    }

    /** Days counted on one device before water was kept in the account. The higher number wins. */
    public function import(Request $request): JsonResponse
    {
        $data = $request->validate([
            'days' => ['required', 'array', 'max:60'],
            'days.*.date' => $this->dateRules(),
            'days.*.ml' => ['required', 'integer', 'between:1,'.WaterLog::MAX_ML],
        ]);

        foreach ($data['days'] as $day) {
            $log = $request->user()->athlete->waterLogs()->firstOrCreate(['date' => $day['date']]);
            $log->update(['ml' => max((int) $log->ml, $day['ml'])]);
        }

        return response()->json(['message' => 'Water saved.']);
    }

    private function dateRules(): array
    {
        return ['required', 'date_format:Y-m-d', 'before_or_equal:'.now(config('fitsync.timezone'))->toDateString()];
    }

    private function day(Request $request, string $date): JsonResponse
    {
        return response()->json(['date' => $date, 'ml' => (int) $request->user()->athlete->waterLogs()->where('date', $date)->value('ml')]);
    }
}
