<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Athlete;
use App\Models\Booking;
use App\Models\Meal;
use App\Models\NutritionPlan;
use App\Models\Reminder;
use App\Models\Supplement;
use App\Models\User;
use App\Services\Notifier;
use App\Services\SharingRequest;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Nutritionist area: clients with their health data (FR 17), weekly or
 * monthly nutrition plans (FR 18) and adherence follow-up (FR 20).
 */
class NutritionistController extends Controller
{
    public function clients(Request $request): JsonResponse
    {
        $nutritionist = $request->user()->nutritionist;
        $today = now(config('fitsync.timezone'))->toDateString();

        $clients = $nutritionist->athletes()->wherePivot('status', 'active')->with('user')->get();
        $pending = $nutritionist->athletes()->wherePivot('status', 'pending')->with('user')->get();

        return response()->json(['data' => $clients->map(function (Athlete $a) use ($nutritionist, $today) {
            $plan = $a->nutritionPlans()
                ->where('nutritionist_id', $nutritionist->nutritionist_id)
                ->where('is_active', true)
                ->whereDate('end_date', '>=', $today)
                ->latest('start_date')
                ->first();

            $next = Booking::where('athlete_id', $a->athlete_id)
                ->where('nutritionist_id', $nutritionist->nutritionist_id)
                ->active()
                ->where('scheduled_at', '>=', now())
                ->orderBy('scheduled_at')
                ->first();

            return $a->toClientArray() + [
                'relationship_status' => $a->pivot->status,
                'since' => $a->pivot->start_date,
                'active_plan' => $plan ? ['nutrition_plan_id' => $plan->nutrition_plan_id, 'title' => $plan->title, 'end_date' => $plan->end_date->format('Y-m-d')] : null,
                'next_session' => $next?->scheduled_at?->toIso8601String(),
            ];
        })->values(), 'requests' => $pending->map(fn (Athlete $a) => [
            // Only what the nutritionist typed: the athlete has not agreed to share anything yet.
            'email' => $a->user?->email,
            'asked_on' => $a->pivot->start_date,
        ])->values()]);
    }

    /** Ask an athlete to become a client. The nutritionist sees nothing until the athlete accepts. */
    public function addClient(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email']]);
        $athlete = User::where('email', mb_strtolower($data['email']))->where('role', User::ROLE_ATHLETE)->first()?->athlete;

        if (! $athlete) {
            return response()->json(['message' => 'No athlete account uses this email.'], 404);
        }

        $problem = SharingRequest::ask($athlete->nutritionists(), $request->user()->nutritionist->nutritionist_id, 'This athlete is already your client.');
        if ($problem) {
            return response()->json(['message' => $problem], 422);
        }

        Notifier::send($athlete->user_id, 'A nutritionist wants to add you', "{$request->user()->name} asks to see your health data and meals. Accept or decline.", 'plan', '/dashboard');

        return response()->json(['message' => 'Request sent. The athlete has to accept it first.'], 201);
    }

    /** FR 17 + FR 20: health data, plans, and the last 14 days of meal logs vs target. */
    public function client(Request $request, string $athleteId): JsonResponse
    {
        $nutritionist = $request->user()->nutritionist;
        $athlete = $this->client_($nutritionist, $athleteId);
        $tz = config('fitsync.timezone');

        $plans = $athlete->nutritionPlans()
            ->where('nutritionist_id', $nutritionist->nutritionist_id)
            ->with(['meals', 'supplements'])
            ->latest('start_date')
            ->get();

        $from = CarbonImmutable::now($tz)->startOfDay()->subDays(13);
        $logs = $athlete->mealLogs()->where('consumed_at', '>=', $from->utc())->orderBy('consumed_at')->get();

        $daily = [];
        for ($i = 0; $i < 14; $i++) {
            $d = $from->addDays($i)->toDateString();
            $target = $plans->first(fn (NutritionPlan $p) => $p->is_active
                && $p->start_date->format('Y-m-d') <= $d && $p->end_date->format('Y-m-d') >= $d)?->daily_calories_target;
            $daily[$d] = ['date' => $d, 'calories' => 0.0, 'protein_g' => 0.0, 'target_calories' => $target === null ? null : (float) $target, 'meals' => 0];
        }

        foreach ($logs as $log) {
            $d = $log->consumed_at->timezone($tz)->toDateString();
            if (isset($daily[$d])) {
                $daily[$d]['calories'] += (float) $log->calories;
                $daily[$d]['protein_g'] += (float) $log->protein_g;
                $daily[$d]['meals']++;
            }
        }

        return response()->json(['data' => [
            'athlete' => $athlete->toClientArray(withHealth: true),
            'plans' => $plans->map(fn (NutritionPlan $p) => $this->planArray($p))->values(),
            'daily_intake' => array_values(array_map(fn ($r) => $r + [
                'calories' => round($r['calories']),
                'protein_g' => round($r['protein_g'], 1),
            ], $daily)),
            'recent_logs' => $logs->sortByDesc('consumed_at')->take(30)->values(),
            'weights' => $athlete->progressWeights()->orderBy('date')->get(['date', 'weight']),
        ]]);
    }

    public function plans(Request $request): JsonResponse
    {
        $plans = $request->user()->nutritionist->nutritionPlans()
            ->with(['meals', 'supplements', 'athlete.user'])
            ->latest('nutrition_plan_id')
            ->get();

        return response()->json(['data' => $plans->map(fn (NutritionPlan $p) => $this->planArray($p))->values()]);
    }

    public function storePlan(Request $request): JsonResponse
    {
        $nutritionist = $request->user()->nutritionist;
        $data = $this->validatePlan($request, true);
        $athlete = $this->client_($nutritionist, (string) $data['athlete_id']);

        $plan = DB::transaction(function () use ($nutritionist, $athlete, $data) {
            $start = CarbonImmutable::createFromFormat('!Y-m-d', $data['start_date']);
            $end = $data['plan_duration_type'] === 'monthly'
                ? $start->addMonthNoOverflow()->subDay()
                : $start->addDays(6);

            // One active plan at a time for a given period (the meal summary needs a single target).
            NutritionPlan::where('athlete_id', $athlete->athlete_id)
                ->where('is_active', true)
                ->whereDate('start_date', '<=', $end->toDateString())
                ->whereDate('end_date', '>=', $start->toDateString())
                ->update(['is_active' => false]);

            $plan = NutritionPlan::create([
                'athlete_id' => $athlete->athlete_id,
                'nutritionist_id' => $nutritionist->nutritionist_id,
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'daily_calories_target' => $data['daily_calories_target'],
                'macros_target' => $data['macros_target'] ?? null,
                'price' => $data['price'] ?? null,
                'plan_duration_type' => $data['plan_duration_type'],
                'start_date' => $start->toDateString(),
                'end_date' => $end->toDateString(),
                'is_active' => true,
            ]);

            $this->syncContent($plan, $data);

            return $plan;
        });

        Notifier::send($athlete->user_id, 'New nutrition plan', "{$request->user()->name} published your plan \"{$plan->title}\". Meal and supplement reminders are on.", 'plan', '/nutrition');

        return response()->json([
            'message' => 'Nutrition plan saved and sent to the athlete.',
            'data' => $this->planArray($plan->fresh(['meals', 'supplements', 'athlete.user'])),
        ], 201);
    }

    /** FR 20: adjust the plan when needed. */
    public function updatePlan(Request $request, string $planId): JsonResponse
    {
        $nutritionist = $request->user()->nutritionist;
        $plan = $nutritionist->nutritionPlans()->findOrFail($planId);
        $this->client_($nutritionist, (string) $plan->athlete_id);
        $data = $this->validatePlan($request, false);

        DB::transaction(function () use ($plan, $data) {
            $plan->update(array_intersect_key($data, array_flip([
                'title', 'description', 'daily_calories_target', 'macros_target', 'price', 'is_active',
            ])));

            if (isset($data['meals']) || isset($data['supplements'])) {
                $this->syncContent($plan, $data);
            }

            if (($data['is_active'] ?? true) === false) {
                Reminder::where('nutrition_plan_id', $plan->nutrition_plan_id)->update(['is_active' => false]);
            }
        });

        Notifier::send($plan->athlete->user_id, 'Nutrition plan updated', "Your plan \"{$plan->title}\" was adjusted by your nutritionist.", 'plan', '/nutrition');

        return response()->json([
            'message' => 'Plan updated.',
            'data' => $this->planArray($plan->fresh(['meals', 'supplements', 'athlete.user'])),
        ]);
    }

    /** Supplements a nutritionist can prescribe (only verified, non-expired products). */
    public function supplements(): JsonResponse
    {
        $items = Supplement::with('distributor')
            ->whereHas('distributor', fn ($q) => $q->where('approval_status', 'approved'))
            ->whereDate('expiry_date', '>=', now()->toDateString())
            ->orderBy('name')
            ->get();

        return response()->json(['data' => $items->map(fn (Supplement $s) => $s->toApiArray())->values()]);
    }

    // ------------------------------------------------------------ helpers

    /** An athlete who shares their data with this nutritionist; anyone else is refused. */
    private function client_($nutritionist, string $athleteId): Athlete
    {
        $athlete = $nutritionist->athletes()->wherePivot('status', 'active')->with(['user'])->where('athletes.athlete_id', $athleteId)->first();

        if (! $athlete) {
            throw ValidationException::withMessages(['athlete_id' => ['This athlete is not one of your clients.']]);
        }

        return $athlete;
    }

    private function validatePlan(Request $request, bool $creating): array
    {
        $req = $creating ? 'required' : 'sometimes';

        return $request->validate([
            'athlete_id' => [$creating ? 'required' : 'prohibited', 'integer'],
            'title' => [$req, 'string', 'max:150'],
            'description' => ['sometimes', 'nullable', 'string', 'max:3000'],
            'daily_calories_target' => [$req, 'numeric', 'min:500', 'max:10000'],
            'macros_target' => ['sometimes', 'nullable', 'array'],
            'macros_target.protein_g' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:1000'],
            'macros_target.carbs_g' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:2000'],
            'macros_target.fat_g' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:1000'],
            'price' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'plan_duration_type' => [$creating ? 'required' : 'prohibited', Rule::in(['weekly', 'monthly'])],
            'start_date' => [$creating ? 'required' : 'prohibited', 'date_format:Y-m-d'],
            'is_active' => [$creating ? 'prohibited' : 'sometimes', 'boolean'],
            'meals' => [$req, 'array', 'min:1', 'max:20'],
            'meals.*.meal_type' => ['required', Rule::in(['breakfast', 'lunch', 'dinner', 'snack', 'pre_workout', 'post_workout'])],
            'meals.*.name' => ['required', 'string', 'max:150'],
            'meals.*.description' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'meals.*.calories' => ['required', 'numeric', 'min:0', 'max:5000'],
            'meals.*.protein_g' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:500'],
            'meals.*.carbs_g' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:1000'],
            'meals.*.fats_g' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:500'],
            'meals.*.scheduled_time' => ['sometimes', 'nullable', 'date_format:H:i'],
            'supplements' => ['sometimes', 'array', 'max:10'],
            'supplements.*.supplement_id' => ['required', 'integer', 'distinct', Rule::exists('supplements', 'supplement_id')],
            'supplements.*.dosage' => ['required', 'string', 'max:60'],
            'supplements.*.frequency' => ['required', 'string', 'max:60'],
            'supplements.*.timing' => ['sometimes', 'nullable', 'string', 'max:60'],
            'supplements.*.remind_time' => ['sometimes', 'nullable', 'date_format:H:i'],
        ], [
            'meals.required' => 'Add at least one meal to the plan.',
        ]);
    }

    /** Replaces meals/supplements and (re)creates the athlete's reminders for them. */
    private function syncContent(NutritionPlan $plan, array $data): void
    {
        $athleteUserId = $plan->athlete->user_id;

        if (isset($data['meals'])) {
            $plan->meals()->delete();

            foreach ($data['meals'] as $meal) {
                $plan->meals()->create([
                    'meal_type' => $meal['meal_type'],
                    'name' => $meal['name'],
                    'description' => $meal['description'] ?? null,
                    'calories' => $meal['calories'],
                    'protein_g' => $meal['protein_g'] ?? null,
                    'carbs_g' => $meal['carbs_g'] ?? null,
                    'fats_g' => $meal['fats_g'] ?? null,
                    'scheduled_time' => $meal['scheduled_time'] ?? null,
                ]);
            }

            Reminder::where('nutrition_plan_id', $plan->nutrition_plan_id)->where('reminder_type', 'meal')->delete();

            foreach ($plan->meals()->whereNotNull('scheduled_time')->get() as $meal) {
                Reminder::create([
                    'user_id' => $athleteUserId,
                    'nutrition_plan_id' => $plan->nutrition_plan_id,
                    'title' => 'Meal time: '.$meal->name,
                    'reminder_type' => 'meal',
                    'remind_time' => substr((string) $meal->scheduled_time, 0, 5),
                    'recurrence' => 'daily',
                    'is_active' => true,
                ]);
            }
        }

        if (isset($data['supplements'])) {
            $plan->supplements()->sync(collect($data['supplements'])->mapWithKeys(fn ($s) => [
                $s['supplement_id'] => [
                    'dosage' => $s['dosage'],
                    'frequency' => $s['frequency'],
                    'timing' => $s['timing'] ?? null,
                ],
            ])->all());

            Reminder::where('nutrition_plan_id', $plan->nutrition_plan_id)->where('reminder_type', 'supplement')->delete();

            foreach ($data['supplements'] as $s) {
                if (empty($s['remind_time'])) {
                    continue;
                }

                $name = Supplement::find($s['supplement_id'])?->name ?? 'supplement';

                Reminder::create([
                    'user_id' => $athleteUserId,
                    'nutrition_plan_id' => $plan->nutrition_plan_id,
                    'supplement_id' => $s['supplement_id'],
                    'title' => "Take {$s['dosage']} of {$name}",
                    'reminder_type' => 'supplement',
                    'remind_time' => $s['remind_time'],
                    'recurrence' => 'daily',
                    'is_active' => true,
                ]);
            }
        }
    }

    public static function planArray(NutritionPlan $p): array
    {
        return [
            'nutrition_plan_id' => $p->nutrition_plan_id,
            'athlete_id' => $p->athlete_id,
            'athlete_name' => $p->athlete?->user?->name,
            'nutritionist_id' => $p->nutritionist_id,
            'nutritionist_name' => $p->nutritionist?->user?->name,
            'title' => $p->title,
            'description' => $p->description,
            'daily_calories_target' => (float) $p->daily_calories_target,
            'macros_target' => $p->macros_target,
            'price' => $p->price === null ? null : (float) $p->price,
            'plan_duration_type' => $p->plan_duration_type,
            'start_date' => $p->start_date?->format('Y-m-d'),
            'end_date' => $p->end_date?->format('Y-m-d'),
            'is_active' => $p->is_active,
            'meals' => $p->meals->sortBy('scheduled_time')->map(fn (Meal $m) => [
                'meal_id' => $m->meal_id,
                'meal_type' => $m->meal_type,
                'name' => $m->name,
                'description' => $m->description,
                'calories' => (float) $m->calories,
                'protein_g' => $m->protein_g === null ? null : (float) $m->protein_g,
                'carbs_g' => $m->carbs_g === null ? null : (float) $m->carbs_g,
                'fats_g' => $m->fats_g === null ? null : (float) $m->fats_g,
                'scheduled_time' => $m->scheduled_time ? substr((string) $m->scheduled_time, 0, 5) : null,
            ])->values(),
            'supplements' => $p->supplements->map(fn (Supplement $s) => [
                'supplement_id' => $s->supplement_id,
                'name' => $s->name,
                'brand' => $s->brand,
                'dosage' => $s->pivot->dosage,
                'frequency' => $s->pivot->frequency,
                'timing' => $s->pivot->timing,
            ])->values(),
        ];
    }
}
