<?php

namespace App\Support;

/**
 * Which muscles an exercise trains, for the body map.
 * A working set counts 1 for each main muscle and 0.5 for each helper muscle.
 */
class Muscles
{
    /** Exercise name => [main muscles, helper muscles] */
    private const EXERCISES = [
        // legs
        'Barbell Back Squat' => [['quads', 'glutes'], ['hamstrings', 'adductors', 'lower_back']],
        'Goblet Squat' => [['quads', 'glutes'], ['adductors', 'abs']],
        'Romanian Deadlift' => [['hamstrings', 'glutes'], ['lower_back', 'forearms']],
        'Walking Lunge' => [['quads', 'glutes'], ['hamstrings', 'adductors']],
        'Leg Press' => [['quads'], ['glutes', 'hamstrings']],
        'Standing Calf Raise' => [['calves'], []],
        'Front Squat' => [['quads'], ['glutes', 'abs', 'upper_back']],
        'Bulgarian Split Squat' => [['quads', 'glutes'], ['hamstrings', 'adductors']],
        'Hip Thrust' => [['glutes'], ['hamstrings']],
        'Leg Extension' => [['quads'], []],
        'Lying Leg Curl' => [['hamstrings'], ['calves']],
        'Seated Leg Curl' => [['hamstrings'], ['calves']],
        'Hack Squat' => [['quads'], ['glutes']],
        'Sumo Deadlift' => [['glutes', 'adductors'], ['quads', 'hamstrings', 'lower_back', 'traps', 'forearms']],
        'Dumbbell Romanian Deadlift' => [['hamstrings', 'glutes'], ['lower_back', 'forearms']],
        'Step-up' => [['quads', 'glutes'], ['hamstrings']],
        'Hip Abduction' => [['abductors'], ['glutes']],
        'Hip Adduction' => [['adductors'], []],
        'Seated Calf Raise' => [['calves'], []],
        'Bodyweight Squat' => [['quads'], ['glutes', 'hamstrings']],
        'Glute Bridge' => [['glutes'], ['hamstrings']],
        'Wall Sit' => [['quads'], ['glutes']],
        // chest
        'Barbell Bench Press' => [['chest'], ['shoulders', 'triceps']],
        'Incline Dumbbell Press' => [['chest'], ['shoulders', 'triceps']],
        'Push-up' => [['chest'], ['shoulders', 'triceps', 'abs']],
        'Cable Fly' => [['chest'], ['shoulders']],
        'Dumbbell Bench Press' => [['chest'], ['shoulders', 'triceps']],
        'Incline Barbell Bench Press' => [['chest'], ['shoulders', 'triceps']],
        'Decline Bench Press' => [['chest'], ['shoulders', 'triceps']],
        'Chest Press Machine' => [['chest'], ['shoulders', 'triceps']],
        'Pec Deck' => [['chest'], ['shoulders']],
        'Dumbbell Fly' => [['chest'], ['shoulders']],
        'Chest Dip' => [['chest'], ['triceps', 'shoulders']],
        'Incline Push-up' => [['chest'], ['shoulders', 'triceps']],
        // back
        'Pull-up' => [['lats'], ['upper_back', 'biceps', 'forearms']],
        'Lat Pulldown' => [['lats'], ['upper_back', 'biceps']],
        'Bent-over Barbell Row' => [['upper_back', 'lats'], ['biceps', 'lower_back', 'traps']],
        'Seated Cable Row' => [['upper_back', 'lats'], ['biceps', 'traps']],
        'Deadlift' => [['glutes', 'lower_back', 'hamstrings'], ['quads', 'traps', 'upper_back', 'forearms']],
        'Chin-up' => [['lats', 'biceps'], ['upper_back', 'forearms']],
        'One-arm Dumbbell Row' => [['lats', 'upper_back'], ['biceps']],
        'T-Bar Row' => [['upper_back', 'lats'], ['biceps', 'lower_back', 'traps']],
        'Machine Row' => [['upper_back', 'lats'], ['biceps']],
        'Straight-arm Pulldown' => [['lats'], ['triceps']],
        'Close-grip Lat Pulldown' => [['lats'], ['upper_back', 'biceps']],
        'Back Extension' => [['lower_back'], ['glutes', 'hamstrings']],
        'Rack Pull' => [['lower_back', 'traps'], ['glutes', 'upper_back', 'forearms']],
        'Barbell Shrug' => [['traps'], ['forearms']],
        'Inverted Row' => [['upper_back', 'lats'], ['biceps']],
        // shoulders
        'Overhead Press' => [['shoulders'], ['triceps', 'traps']],
        'Dumbbell Lateral Raise' => [['shoulders'], ['traps']],
        'Face Pull' => [['shoulders', 'upper_back'], ['traps']],
        'Seated Dumbbell Shoulder Press' => [['shoulders'], ['triceps']],
        'Arnold Press' => [['shoulders'], ['triceps']],
        'Machine Shoulder Press' => [['shoulders'], ['triceps']],
        'Cable Lateral Raise' => [['shoulders'], ['traps']],
        'Rear Delt Fly' => [['shoulders'], ['upper_back']],
        'Reverse Pec Deck' => [['shoulders'], ['upper_back']],
        'Front Raise' => [['shoulders'], ['chest']],
        'Upright Row' => [['shoulders', 'traps'], ['biceps']],
        'Pike Push-up' => [['shoulders'], ['triceps', 'chest']],
        // arms
        'Barbell Curl' => [['biceps'], ['forearms']],
        'Hammer Curl' => [['biceps', 'forearms'], []],
        'Triceps Rope Pushdown' => [['triceps'], []],
        'Bench Dip' => [['triceps'], ['chest', 'shoulders']],
        'Dumbbell Curl' => [['biceps'], ['forearms']],
        'EZ-bar Curl' => [['biceps'], ['forearms']],
        'Preacher Curl' => [['biceps'], ['forearms']],
        'Incline Dumbbell Curl' => [['biceps'], ['forearms']],
        'Cable Curl' => [['biceps'], ['forearms']],
        'Concentration Curl' => [['biceps'], []],
        'Skull Crusher' => [['triceps'], []],
        'Overhead Triceps Extension' => [['triceps'], []],
        'Close-grip Bench Press' => [['triceps'], ['chest', 'shoulders']],
        'Triceps Bar Pushdown' => [['triceps'], []],
        'Triceps Dip' => [['triceps'], ['chest', 'shoulders']],
        'Wrist Curl' => [['forearms'], []],
        // core
        'Plank' => [['abs'], ['obliques', 'lower_back']],
        'Hanging Knee Raise' => [['abs'], ['obliques', 'forearms']],
        'Russian Twist' => [['obliques'], ['abs']],
        'Dead Bug' => [['abs'], ['obliques']],
        'Crunch' => [['abs'], []],
        'Cable Crunch' => [['abs'], ['obliques']],
        'Hanging Leg Raise' => [['abs'], ['obliques', 'forearms']],
        'Ab Wheel Rollout' => [['abs'], ['obliques', 'lats', 'shoulders']],
        'Side Plank' => [['obliques'], ['abs', 'abductors']],
        'Mountain Climber' => [['abs'], ['obliques', 'shoulders', 'quads']],
        'Leg Raise' => [['abs'], []],
        'Bicycle Crunch' => [['abs', 'obliques'], []],
        // cardio
        'Treadmill Run' => [['cardio'], ['quads', 'hamstrings', 'calves']],
        'Outdoor Run' => [['cardio'], ['quads', 'hamstrings', 'calves']],
        'Walking' => [['cardio'], ['calves', 'glutes']],
        'Stationary Bike Intervals' => [['cardio'], ['quads', 'calves']],
        'Cycling' => [['cardio'], ['quads', 'calves']],
        'Jump Rope' => [['cardio'], ['calves']],
        'Rowing Machine' => [['cardio'], ['upper_back', 'lats', 'quads']],
        'Elliptical' => [['cardio'], ['quads', 'glutes']],
        'Stair Climber' => [['cardio'], ['quads', 'glutes', 'calves']],
        'Swimming' => [['cardio'], ['lats', 'shoulders', 'upper_back']],
        // full body
        'Burpee' => [['quads', 'chest'], ['shoulders', 'triceps', 'abs']],
        'Kettlebell Swing' => [['glutes', 'hamstrings'], ['lower_back', 'shoulders', 'forearms']],
        'Clean and Press' => [['shoulders', 'quads', 'glutes'], ['traps', 'triceps', 'hamstrings', 'lower_back']],
        'Thruster' => [['quads', 'shoulders'], ['glutes', 'triceps']],
        "Farmer's Walk" => [['forearms', 'traps'], ['abs', 'calves']],
        'Kettlebell Goblet Squat' => [['quads', 'glutes'], ['adductors', 'abs']],
        'Battle Ropes' => [['shoulders'], ['forearms', 'abs', 'biceps']],
    ];

    /** Fallback for exercises a trainer added, which only have a muscle group. */
    private const GROUPS = [
        'legs' => [['quads', 'hamstrings', 'glutes'], ['calves']],
        'chest' => [['chest'], ['shoulders', 'triceps']],
        'back' => [['lats', 'upper_back'], ['traps', 'biceps']],
        'shoulders' => [['shoulders'], ['triceps', 'traps']],
        'arms' => [['biceps', 'triceps'], ['forearms']],
        'core' => [['abs'], ['obliques']],
        'cardio' => [['cardio'], []],
        'full_body' => [['quads', 'glutes', 'chest', 'upper_back', 'shoulders'], ['abs']],
    ];

    /** @return array{0: string[], 1: string[]} main and helper muscles */
    public static function of(string $exercise, ?string $group): array
    {
        return self::EXERCISES[$exercise] ?? self::GROUPS[$group] ?? [[], []];
    }

    /**
     * Sets per muscle, most trained first.
     *
     * @param  iterable<array{name: string, group: ?string, sets: int}>  $rows
     * @return array<int, array{muscle: string, sets: float}>
     */
    public static function tally(iterable $rows): array
    {
        $sets = [];
        foreach ($rows as $row) {
            foreach (self::of($row['name'], $row['group']) as $i => $muscles) {
                foreach ($muscles as $muscle) {
                    $sets[$muscle] = ($sets[$muscle] ?? 0) + $row['sets'] * ($i === 0 ? 1 : 0.5);
                }
            }
        }
        $sets = array_filter($sets);
        arsort($sets);

        return array_map(fn ($m) => ['muscle' => $m, 'sets' => (float) $sets[$m]], array_keys($sets));
    }
}
