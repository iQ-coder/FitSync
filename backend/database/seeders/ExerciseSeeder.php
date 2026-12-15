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
            ['Plank', 'core', 'bodyweight', 'beginner', 'Forearms under shoulders, body straight from head to heels, hold while breathing steadily.', 'duration'],
            ['Hanging Knee Raise', 'core', 'bodyweight', 'intermediate', 'Hang from a bar and lift the knees to the chest without swinging.'],
            ['Russian Twist', 'core', 'bodyweight', 'beginner', 'Seated with feet raised, rotate the torso side to side touching the floor.'],
            ['Dead Bug', 'core', 'bodyweight', 'beginner', 'On your back, extend opposite arm and leg while keeping the lower back on the floor.'],
            ['Treadmill Run', 'cardio', 'treadmill', 'beginner', 'Steady pace run.', 'distance_time'],
            ['Stationary Bike Intervals', 'cardio', 'bike', 'intermediate', '30 seconds hard / 60 seconds easy.', 'duration'],
            ['Jump Rope', 'cardio', 'jump rope', 'beginner', 'Light bounces on the balls of the feet.', 'duration'],
            ['Burpee', 'full_body', 'bodyweight', 'intermediate', 'Squat, kick the feet back, push-up, jump the feet in and jump up.'],
            ['Kettlebell Swing', 'full_body', 'kettlebell', 'intermediate', 'Hinge and snap the hips forward to swing the bell to chest height.'],

            // ---- more exercises for the workout logger ----
            // legs
            ['Front Squat', 'legs', 'barbell', 'advanced', 'Bar on the front of the shoulders, elbows high, squat down with an upright torso.'],
            ['Bulgarian Split Squat', 'legs', 'dumbbell', 'intermediate', 'Rear foot on a bench, lower the back knee towards the floor, drive up through the front heel.'],
            ['Hip Thrust', 'legs', 'barbell', 'intermediate', 'Upper back on a bench, bar over the hips, drive the hips up and squeeze the glutes at the top.'],
            ['Leg Extension', 'legs', 'machine', 'beginner', 'Extend the knees until the legs are straight, lower slowly.'],
            ['Lying Leg Curl', 'legs', 'machine', 'beginner', 'Curl the heels towards the glutes, keep the hips on the pad.'],
            ['Seated Leg Curl', 'legs', 'machine', 'beginner', 'Curl the pad down and under the seat, return under control.'],
            ['Hack Squat', 'legs', 'machine', 'intermediate', 'Shoulders under the pads, lower until thighs are parallel, press back up.'],
            ['Sumo Deadlift', 'legs', 'barbell', 'intermediate', 'Wide stance, hands inside the knees, push the knees out and stand up with the bar close.'],
            ['Dumbbell Romanian Deadlift', 'legs', 'dumbbell', 'beginner', 'Hinge at the hips with soft knees, lower the dumbbells along the legs, stand by squeezing the glutes.'],
            ['Step-up', 'legs', 'dumbbell', 'beginner', 'Step onto a box with one foot, stand fully, step down under control.'],
            ['Hip Abduction', 'legs', 'machine', 'beginner', 'Push the knees out against the pads, return slowly.'],
            ['Hip Adduction', 'legs', 'machine', 'beginner', 'Squeeze the knees together against the pads, return slowly.'],
            ['Seated Calf Raise', 'legs', 'machine', 'beginner', 'Knees under the pad, raise the heels as high as possible, lower fully.'],
            ['Bodyweight Squat', 'legs', 'bodyweight', 'beginner', 'Sit back and down with the chest up, stand back up.'],
            ['Glute Bridge', 'legs', 'bodyweight', 'beginner', 'On your back with knees bent, lift the hips until the body is straight from knees to shoulders.'],
            ['Wall Sit', 'legs', 'bodyweight', 'beginner', 'Back against a wall, knees at 90 degrees, hold the position.', 'duration'],
            // chest
            ['Dumbbell Bench Press', 'chest', 'dumbbell', 'beginner', 'Lower the dumbbells to the sides of the chest, press up until the arms are straight.'],
            ['Incline Barbell Bench Press', 'chest', 'barbell', 'intermediate', 'On an incline bench, lower the bar to the upper chest, press up.'],
            ['Decline Bench Press', 'chest', 'barbell', 'intermediate', 'On a decline bench, lower the bar to the lower chest, press up.'],
            ['Chest Press Machine', 'chest', 'machine', 'beginner', 'Press the handles forward until the arms are straight, return slowly.'],
            ['Pec Deck', 'chest', 'machine', 'beginner', 'Bring the pads together in front of the chest, open slowly.'],
            ['Dumbbell Fly', 'chest', 'dumbbell', 'intermediate', 'With slightly bent elbows, open the arms wide, then bring the dumbbells together over the chest.'],
            ['Chest Dip', 'chest', 'bodyweight', 'intermediate', 'Lean forward on the bars, lower until the shoulders are below the elbows, press up.'],
            ['Incline Push-up', 'chest', 'bodyweight', 'beginner', 'Hands on a bench, lower the chest to the bench and push back up.'],
            // back
            ['Chin-up', 'back', 'bodyweight', 'intermediate', 'Palms facing you, pull until the chin passes the bar, lower fully.'],
            ['One-arm Dumbbell Row', 'back', 'dumbbell', 'beginner', 'One hand and knee on a bench, row the dumbbell to the hip.'],
            ['T-Bar Row', 'back', 'barbell', 'intermediate', 'Hinge over the bar, row the handle to the chest keeping the back flat.'],
            ['Machine Row', 'back', 'machine', 'beginner', 'Chest on the pad, row the handles back squeezing the shoulder blades.'],
            ['Straight-arm Pulldown', 'back', 'cable', 'beginner', 'With straight arms, pull the bar down to the thighs using the lats.'],
            ['Close-grip Lat Pulldown', 'back', 'cable', 'beginner', 'With a close neutral grip, pull the handle to the upper chest.'],
            ['Back Extension', 'back', 'bodyweight', 'beginner', 'Hips on the pad, lower the torso and raise it until the body is straight.'],
            ['Rack Pull', 'back', 'barbell', 'intermediate', 'Bar on pins at knee height, stand up by driving the hips forward.'],
            ['Barbell Shrug', 'back', 'barbell', 'beginner', 'Lift the shoulders straight up towards the ears, pause, lower.'],
            ['Inverted Row', 'back', 'bodyweight', 'beginner', 'Hang under a bar with straight body, pull the chest to the bar.'],
            // shoulders
            ['Seated Dumbbell Shoulder Press', 'shoulders', 'dumbbell', 'beginner', 'Press the dumbbells from shoulder height to overhead, lower under control.'],
            ['Arnold Press', 'shoulders', 'dumbbell', 'intermediate', 'Start with palms facing you, rotate them out as you press overhead.'],
            ['Machine Shoulder Press', 'shoulders', 'machine', 'beginner', 'Press the handles overhead until the arms are straight, return slowly.'],
            ['Cable Lateral Raise', 'shoulders', 'cable', 'beginner', 'Raise the handle out to the side up to shoulder height, lower slowly.'],
            ['Rear Delt Fly', 'shoulders', 'dumbbell', 'beginner', 'Bent over, raise the dumbbells out to the sides squeezing the rear shoulders.'],
            ['Reverse Pec Deck', 'shoulders', 'machine', 'beginner', 'Facing the machine, open the arms back to shoulder level.'],
            ['Front Raise', 'shoulders', 'dumbbell', 'beginner', 'Raise the dumbbells in front of you to shoulder height, lower slowly.'],
            ['Upright Row', 'shoulders', 'barbell', 'intermediate', 'Pull the bar up along the body to chest height, elbows leading.'],
            ['Pike Push-up', 'shoulders', 'bodyweight', 'intermediate', 'Hips high, lower the head towards the floor between the hands, push back up.'],
            // arms
            ['Dumbbell Curl', 'arms', 'dumbbell', 'beginner', 'Curl the dumbbells to the shoulders, turning the palms up, lower fully.'],
            ['EZ-bar Curl', 'arms', 'barbell', 'beginner', 'Grip the angled bar, curl to the shoulders without swinging.'],
            ['Preacher Curl', 'arms', 'machine', 'beginner', 'Arms on the pad, curl up and lower until the arms are almost straight.'],
            ['Incline Dumbbell Curl', 'arms', 'dumbbell', 'intermediate', 'Lying back on an incline bench, curl the dumbbells with the elbows behind the body.'],
            ['Cable Curl', 'arms', 'cable', 'beginner', 'Curl the bar from the low pulley to the shoulders, lower slowly.'],
            ['Concentration Curl', 'arms', 'dumbbell', 'beginner', 'Seated, elbow against the inner thigh, curl the dumbbell up.'],
            ['Skull Crusher', 'arms', 'barbell', 'intermediate', 'Lying down, lower the bar to the forehead by bending the elbows, extend back up.'],
            ['Overhead Triceps Extension', 'arms', 'dumbbell', 'beginner', 'Hold a dumbbell overhead with both hands, lower it behind the head, extend.'],
            ['Close-grip Bench Press', 'arms', 'barbell', 'intermediate', 'Hands shoulder-width apart, lower the bar to the lower chest, press up.'],
            ['Triceps Bar Pushdown', 'arms', 'cable', 'beginner', 'Elbows at your sides, push the bar down until the arms are straight.'],
            ['Triceps Dip', 'arms', 'bodyweight', 'intermediate', 'Upright on the bars, lower until elbows reach 90 degrees, press up.'],
            ['Wrist Curl', 'arms', 'dumbbell', 'beginner', 'Forearms on a bench, curl the wrists up and lower slowly.'],
            // core
            ['Crunch', 'core', 'bodyweight', 'beginner', 'Lift the shoulders off the floor by curling the spine, lower slowly.'],
            ['Cable Crunch', 'core', 'cable', 'intermediate', 'Kneeling, pull the rope down by curling the spine towards the knees.'],
            ['Hanging Leg Raise', 'core', 'bodyweight', 'advanced', 'Hang from a bar and raise straight legs to hip height or higher.'],
            ['Ab Wheel Rollout', 'core', 'bodyweight', 'intermediate', 'On your knees, roll the wheel forward as far as you can control, roll back.'],
            ['Side Plank', 'core', 'bodyweight', 'beginner', 'On one forearm with the body straight, hold the hips up.', 'duration'],
            ['Mountain Climber', 'core', 'bodyweight', 'beginner', 'In a push-up position, drive the knees to the chest one after the other.'],
            ['Leg Raise', 'core', 'bodyweight', 'beginner', 'Lying on your back, raise straight legs to vertical, lower slowly.'],
            ['Bicycle Crunch', 'core', 'bodyweight', 'beginner', 'Bring opposite elbow and knee together, alternating sides.'],
            // cardio
            ['Outdoor Run', 'cardio', 'bodyweight', 'beginner', 'Run at a steady pace.', 'distance_time'],
            ['Walking', 'cardio', 'bodyweight', 'beginner', 'Brisk walk.', 'distance_time'],
            ['Cycling', 'cardio', 'bike', 'beginner', 'Ride at a steady pace.', 'distance_time'],
            ['Rowing Machine', 'cardio', 'rowing machine', 'beginner', 'Push with the legs, then pull the handle to the lower ribs.', 'distance_time'],
            ['Elliptical', 'cardio', 'elliptical', 'beginner', 'Steady pace with an upright posture.', 'duration'],
            ['Stair Climber', 'cardio', 'machine', 'beginner', 'Climb at a steady pace without leaning on the rails.', 'duration'],
            ['Swimming', 'cardio', 'pool', 'intermediate', 'Swim at a steady pace.', 'distance_time'],
            // full body
            ['Clean and Press', 'full_body', 'barbell', 'advanced', 'Pull the bar from the floor to the shoulders, then press it overhead.'],
            ['Thruster', 'full_body', 'dumbbell', 'intermediate', 'Front squat the dumbbells, then press them overhead as you stand.'],
            ['Farmer\'s Walk', 'full_body', 'dumbbell', 'beginner', 'Carry heavy dumbbells at your sides, walk tall with small steps.', 'duration'],
            ['Kettlebell Goblet Squat', 'full_body', 'kettlebell', 'beginner', 'Hold the bell at the chest, squat down between the knees, stand up.'],
            ['Battle Ropes', 'full_body', 'ropes', 'intermediate', 'Make fast waves with both ropes, keeping the knees bent.', 'duration'],
        ];

        foreach ($exercises as $row) {
            [$name, $group, $equipment, $difficulty, $instructions] = $row;
            // 6th value = what a set records; bodyweight moves default to reps only.
            $tracking = $row[5] ?? ($equipment === 'bodyweight' ? 'reps' : 'weight_reps');

            Exercise::updateOrCreate(
                ['name' => $name, 'created_by_trainer_id' => null],
                [
                    'muscle_group' => $group,
                    'equipment' => $equipment,
                    'difficulty' => $difficulty,
                    'instructions' => $instructions,
                    'tracking' => $tracking,
                ]
            );
        }
    }
}
