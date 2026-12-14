<?php

namespace Database\Seeders;

use App\Models\Exercise;
use Illuminate\Database\Seeder;

/** Built-in exercise catalog used by the program builder. Safe to run repeatedly. */
class ExerciseSeeder extends Seeder
{
    public function run(): void
    {
        $exercises = [
            // name, muscle group, equipment, difficulty, instructions
            ['Barbell Back Squat', 'legs', 'barbell', 'intermediate', 'Feet shoulder-width apart, brace your core, sit back and down until thighs are parallel, drive up through the heels.'],
            ['Goblet Squat', 'legs', 'dumbbell', 'beginner', 'Hold a dumbbell at chest height, squat down keeping the chest up and elbows inside the knees.'],
            ['Romanian Deadlift', 'legs', 'barbell', 'intermediate', 'Hinge at the hips with a slight knee bend, lower the bar along the legs, squeeze the glutes to stand.'],
            ['Walking Lunge', 'legs', 'bodyweight', 'beginner', 'Step forward and lower the back knee towards the floor, push through the front heel into the next step.'],
            ['Leg Press', 'legs', 'machine', 'beginner', 'Place feet mid-platform, lower until knees reach 90 degrees, press without locking the knees.'],
            ['Standing Calf Raise', 'legs', 'machine', 'beginner', 'Rise onto the balls of the feet, pause at the top, lower slowly below the platform level.'],
            ['Barbell Bench Press', 'chest', 'barbell', 'intermediate', 'Shoulder blades retracted, lower the bar to mid-chest, press up in a slight arc.'],
            ['Incline Dumbbell Press', 'chest', 'dumbbell', 'intermediate', 'On a 30-degree bench, press the dumbbells up and slightly together, lower under control.'],
            ['Push-up', 'chest', 'bodyweight', 'beginner', 'Hands under shoulders, body in a straight line, lower the chest to the floor and push back up.'],
            ['Cable Fly', 'chest', 'cable', 'intermediate', 'With a slight elbow bend, bring the handles together in front of the chest, return slowly.'],
            ['Pull-up', 'back', 'bodyweight', 'advanced', 'From a dead hang, pull until the chin passes the bar, lower to full extension.'],
            ['Lat Pulldown', 'back', 'machine', 'beginner', 'Pull the bar to the upper chest leading with the elbows, control the return.'],
            ['Bent-over Barbell Row', 'back', 'barbell', 'intermediate', 'Hinge to 45 degrees, row the bar to the lower ribs, keep the back neutral.'],
            ['Seated Cable Row', 'back', 'cable', 'beginner', 'Sit tall, pull the handle to the stomach squeezing the shoulder blades, extend slowly.'],
            ['Deadlift', 'back', 'barbell', 'advanced', 'Bar over mid-foot, neutral spine, push the floor away and lock out hips and knees together.'],
            ['Overhead Press', 'shoulders', 'barbell', 'intermediate', 'Press the bar from the collarbone to overhead, keep the core tight and ribs down.'],
            ['Dumbbell Lateral Raise', 'shoulders', 'dumbbell', 'beginner', 'Raise the dumbbells to shoulder height with soft elbows, lower slowly.'],
            ['Face Pull', 'shoulders', 'cable', 'beginner', 'Pull the rope towards the face with elbows high, rotate the hands out at the end.'],
            ['Barbell Curl', 'arms', 'barbell', 'beginner', 'Elbows pinned to the sides, curl the bar to the shoulders, lower fully.'],
            ['Hammer Curl', 'arms', 'dumbbell', 'beginner', 'Neutral grip, curl the dumbbells without swinging the torso.'],
            ['Triceps Rope Pushdown', 'arms', 'cable', 'beginner', 'Elbows by your sides, push the rope down and spread it at the bottom.'],
            ['Bench Dip', 'arms', 'bodyweight', 'beginner', 'Hands on a bench behind you, lower until elbows reach 90 degrees, press back up.'],
            ['Plank', 'core', 'bodyweight', 'beginner', 'Forearms under shoulders, body straight from head to heels, hold while breathing steadily. Reps = seconds.'],
            ['Hanging Knee Raise', 'core', 'bodyweight', 'intermediate', 'Hang from a bar and lift the knees to the chest without swinging.'],
            ['Russian Twist', 'core', 'bodyweight', 'beginner', 'Seated with feet raised, rotate the torso side to side touching the floor.'],
            ['Dead Bug', 'core', 'bodyweight', 'beginner', 'On your back, extend opposite arm and leg while keeping the lower back on the floor.'],
            ['Treadmill Run', 'cardio', 'treadmill', 'beginner', 'Steady pace run. Reps = minutes.'],
            ['Stationary Bike Intervals', 'cardio', 'bike', 'intermediate', '30 seconds hard / 60 seconds easy. Reps = rounds.'],
            ['Jump Rope', 'cardio', 'jump rope', 'beginner', 'Light bounces on the balls of the feet. Reps = seconds.'],
            ['Burpee', 'full_body', 'bodyweight', 'intermediate', 'Squat, kick the feet back, push-up, jump the feet in and jump up.'],
            ['Kettlebell Swing', 'full_body', 'kettlebell', 'intermediate', 'Hinge and snap the hips forward to swing the bell to chest height.'],
        ];

        foreach ($exercises as [$name, $group, $equipment, $difficulty, $instructions]) {
            Exercise::updateOrCreate(
                ['name' => $name, 'created_by_trainer_id' => null],
                [
                    'muscle_group' => $group,
                    'equipment' => $equipment,
                    'difficulty' => $difficulty,
                    'instructions' => $instructions,
                ]
            );
        }
    }
}
