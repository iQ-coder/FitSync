<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Exercise;
use App\Services\WorkoutLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Exercise catalog; trainers can add their own exercises with a demo video link. */
class ExerciseController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'q' => ['sometimes', 'nullable', 'string', 'max:100'],
            'muscle_group' => ['sometimes', 'nullable', 'string', 'max:60'],
        ]);

        // Trainers see their own custom exercises; athletes see those of their trainers.
        $user = $request->user();
        $trainerIds = $user->trainer
            ? [$user->trainer->trainer_id]
            : ($user->athlete?->trainingPlans()->whereNotNull('trainer_id')->pluck('trainer_id')->unique()->all() ?? []);

        $exercises = Exercise::query()
            ->where(fn ($q) => $q->whereNull('created_by_trainer_id')
                ->when($trainerIds, fn ($q2) => $q2->orWhereIn('created_by_trainer_id', $trainerIds)))
            ->when($data['q'] ?? null, fn ($q, $term) => $q->where('name', 'like', "%{$term}%"))
            ->when($data['muscle_group'] ?? null, fn ($q, $g) => $q->where('muscle_group', $g))
            ->orderBy('muscle_group')
            ->orderBy('name')
            ->get();

        return response()->json(['data' => $exercises]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'muscle_group' => ['required', 'string', 'max:60'],
            'equipment' => ['nullable', 'string', 'max:60'],
            'difficulty' => ['required', Rule::in(['beginner', 'intermediate', 'advanced'])],
            'instructions' => ['nullable', 'string', 'max:3000'],
            'video_url' => ['nullable', 'url', 'max:255'],
            // What a set records when athletes log this exercise.
            'tracking' => ['sometimes', Rule::in(WorkoutLogger::TRACKING)],
        ]);

        $exercise = Exercise::create($data + ['created_by_trainer_id' => $request->user()->trainer->trainer_id]);

        return response()->json(['message' => 'Exercise added.', 'data' => $exercise], 201);
    }
}
