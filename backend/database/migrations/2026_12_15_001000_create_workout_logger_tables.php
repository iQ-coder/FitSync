<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Set-by-set workout logging: a workout (workout_sessions) has exercises, and
 * each exercise has sets (warm-up / normal / drop / failure). Routines are
 * reusable workout templates.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exercises', function (Blueprint $table) {
            // What a set records: weight_reps | reps | duration | distance_time
            $table->string('tracking', 20)->default('weight_reps')->after('equipment');
        });

        Schema::table('workout_sessions', function (Blueprint $table) {
            $table->string('title', 120)->nullable()->after('training_plan_id');
            $table->unsignedBigInteger('routine_id')->nullable()->after('title');
            $table->timestamp('started_at')->nullable()->after('session_date');
            $table->timestamp('finished_at')->nullable()->after('started_at');
            $table->unsignedInteger('duration_seconds')->nullable()->after('duration_minutes');
            // Totals stored at save time so the history list stays fast.
            $table->decimal('volume_kg', 12, 2)->default(0)->after('duration_seconds');
            $table->unsignedSmallInteger('sets_count')->default(0)->after('volume_kg');
            $table->unsignedSmallInteger('records_count')->default(0)->after('sets_count');
        });

        Schema::create('routines', function (Blueprint $table) {
            $table->bigIncrements('routine_id');
            $table->unsignedBigInteger('athlete_id');
            $table->string('title', 120);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->foreign('athlete_id')->references('athlete_id')->on('athletes')->cascadeOnDelete();
        });

        Schema::create('routine_exercises', function (Blueprint $table) {
            $table->bigIncrements('routine_exercise_id');
            $table->unsignedBigInteger('routine_id');
            $table->unsignedBigInteger('exercise_id');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->unsignedSmallInteger('rest_seconds')->default(90);
            $table->unsignedTinyInteger('superset_group')->nullable();
            $table->text('notes')->nullable();
            // Planned sets: [{set_type, weight_kg, reps, duration_seconds, distance_km}]
            $table->json('sets');
            $table->timestamps();

            $table->foreign('routine_id')->references('routine_id')->on('routines')->cascadeOnDelete();
            $table->foreign('exercise_id')->references('exercise_id')->on('exercises')->cascadeOnDelete();
        });

        Schema::create('workout_exercises', function (Blueprint $table) {
            $table->bigIncrements('workout_exercise_id');
            $table->unsignedBigInteger('session_id');
            // Kept nullable with a name snapshot, so history survives if a custom exercise is deleted.
            $table->unsignedBigInteger('exercise_id')->nullable();
            $table->string('exercise_name', 120);
            $table->string('tracking', 20)->default('weight_reps');
            // Set when the workout was started from the trainer's plan.
            $table->unsignedBigInteger('plan_exercise_id')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->unsignedSmallInteger('rest_seconds')->nullable();
            $table->unsignedTinyInteger('superset_group')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->foreign('session_id')->references('session_id')->on('workout_sessions')->cascadeOnDelete();
            $table->foreign('exercise_id')->references('exercise_id')->on('exercises')->nullOnDelete();
            $table->index(['exercise_id', 'session_id']);
        });

        Schema::create('workout_sets', function (Blueprint $table) {
            $table->bigIncrements('set_id');
            $table->unsignedBigInteger('workout_exercise_id');
            $table->unsignedSmallInteger('sort_order')->default(0);
            // normal | warmup | drop | failure
            $table->string('set_type', 10)->default('normal');
            $table->decimal('weight_kg', 7, 2)->nullable();
            $table->unsignedSmallInteger('reps')->nullable();
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->decimal('distance_km', 7, 3)->nullable();
            $table->decimal('rpe', 3, 1)->nullable();
            // This set set a personal record when it was logged.
            $table->boolean('is_record')->default(false);
            $table->timestamps();

            $table->foreign('workout_exercise_id')->references('workout_exercise_id')->on('workout_exercises')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workout_sets');
        Schema::dropIfExists('workout_exercises');
        Schema::dropIfExists('routine_exercises');
        Schema::dropIfExists('routines');

        Schema::table('workout_sessions', function (Blueprint $table) {
            $table->dropColumn(['title', 'routine_id', 'started_at', 'finished_at', 'duration_seconds', 'volume_kg', 'sets_count', 'records_count']);
        });

        Schema::table('exercises', function (Blueprint $table) {
            $table->dropColumn('tracking');
        });
    }
};
