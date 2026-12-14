<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Reminder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** FR 8: smart reminders for workouts and supplement doses. */
class ReminderController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $reminders = $request->user()->reminders()->orderBy('remind_time')->get();

        return response()->json(['data' => $reminders->map(fn (Reminder $r) => $r->toApiArray())->values()]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request, true);
        $reminder = $request->user()->reminders()->create($data + ['is_active' => true]);

        return response()->json(['message' => 'Reminder saved.', 'data' => $reminder->toApiArray()], 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $reminder = $request->user()->reminders()->findOrFail($id);
        $data = $this->validated($request, false);

        // Re-arm a reminder whose time or schedule changed.
        if (array_intersect_key($data, array_flip(['remind_time', 'recurrence', 'remind_date', 'day_of_week']))) {
            $data['last_sent_at'] = null;
        }

        $reminder->update($data);

        return response()->json(['message' => 'Reminder updated.', 'data' => $reminder->fresh()->toApiArray()]);
    }

    public function destroy(Request $request, string $id)
    {
        $request->user()->reminders()->findOrFail($id)->delete();

        return response()->noContent();
    }

    private function validated(Request $request, bool $creating): array
    {
        $req = $creating ? 'required' : 'sometimes';
        $user = $request->user();

        $data = $request->validate([
            'title' => [$req, 'string', 'max:150'],
            'reminder_type' => [$req, Rule::in(['workout', 'supplement', 'meal', 'custom'])],
            'remind_time' => [$req, 'date_format:H:i'],
            'recurrence' => [$req, Rule::in(['once', 'daily', 'weekly'])],
            'remind_date' => ['required_if:recurrence,once', 'nullable', 'date_format:Y-m-d'],
            'day_of_week' => ['required_if:recurrence,weekly', 'nullable', 'integer', 'between:1,7'],
            'is_active' => ['sometimes', 'boolean'],
            'training_plan_id' => ['sometimes', 'nullable', 'integer',
                Rule::exists('training_plans', 'training_plan_id')->where('athlete_id', $user->athlete?->athlete_id ?? 0)],
            'supplement_id' => ['sometimes', 'nullable', 'integer', Rule::exists('supplements', 'supplement_id')],
        ]);

        $recurrence = $data['recurrence'] ?? null;
        if ($recurrence === 'daily') {
            $data['remind_date'] = null;
            $data['day_of_week'] = null;
        } elseif ($recurrence === 'once') {
            $data['day_of_week'] = null;
        } elseif ($recurrence === 'weekly') {
            $data['remind_date'] = null;
        }

        return $data;
    }
}
