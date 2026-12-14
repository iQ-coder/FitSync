<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Training programs (use case "Create Program"): exercise catalog,
 * plans, plan exercises, daily training logs and workout sessions.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exercises', function (Blueprint $table) {
            $table->bigIncrements('exercise_id');
            $table->string('name', 120);
            $table->string('muscle_group', 60);
            $table->string('equipment', 60)->nullable();
            // beginner | intermediate | advanced
            $table->string('difficulty', 20)->default('beginner');
            $table->text('instructions')->nullable();
            $table->string('video_url')->nullable();
            // Null = built-in catalog exercise; set = custom exercise added by a trainer
            $table->unsignedBigInteger('created_by_trainer_id')->nullable();
            $table->timestamps();

            $table->foreign('created_by_trainer_id')->references('trainer_id')->on('trainers')->nullOnDelete();
        });

        Schema::create('training_plans', function (Blueprint $table) {
            $table->bigIncrements('training_plan_id');
            $table->unsignedBigInteger('athlete_id');
            $table->unsignedBigInteger('trainer_id')->nullable();
            $table->string('title', 150);
            $table->text('description')->nullable();
            $table->unsignedSmallInteger('duration_weeks');
            // beginner | intermediate | advanced
            $table->string('difficulty', 20);
            // active | completed | archived
            $table->string('status', 20)->default('active');
            $table->date('start_date');
            $table->date('end_date');
            $table->timestamps();

            $table->foreign('athlete_id')->references('athlete_id')->on('athletes')->cascadeOnDelete();
            $table->foreign('trainer_id')->references('trainer_id')->on('trainers')->nullOnDelete();
        });

        Schema::create('training_plan_exercises', function (Blueprint $table) {
            $table->bigIncrements('plan_exercise_id');
            $table->unsignedBigInteger('training_plan_id');
            $table->unsignedBigInteger('exercise_id');
            // ISO day: 1 = Monday ... 7 = Sunday
            $table->unsignedTinyInteger('day_of_week');
            $table->unsignedSmallInteger('sets');
            $table->unsignedSmallInteger('reps');
            $table->unsignedSmallInteger('rest_seconds')->default(60);
            $table->decimal('target_weight', 6, 2)->nullable();
            $table->string('video_url')->nullable();
            $table->text('notes')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->foreign('training_plan_id')->references('training_plan_id')->on('training_plans')->cascadeOnDelete();
            $table->foreign('exercise_id')->references('exercise_id')->on('exercises')->restrictOnDelete();
        });

        Schema::create('training_logs', function (Blueprint $table) {
            $table->bigIncrements('training_log_id');
            $table->unsignedBigInteger('athlete_id');
            $table->unsignedBigInteger('plan_exercise_id');
            $table->date('completed_date');
            $table->boolean('is_completed')->default(true);
            $table->decimal('actual_weight', 6, 2)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->foreign('athlete_id')->references('athlete_id')->on('athletes')->cascadeOnDelete();
            $table->foreign('plan_exercise_id')->references('plan_exercise_id')->on('training_plan_exercises')->cascadeOnDelete();
            $table->unique(['plan_exercise_id', 'completed_date']);
        });

        Schema::create('workout_sessions', function (Blueprint $table) {
            $table->bigIncrements('session_id');
            $table->unsignedBigInteger('athlete_id');
            $table->unsignedBigInteger('training_plan_id')->nullable();
            $table->date('session_date');
            $table->unsignedSmallInteger('duration_minutes');
            // completed | skipped
            $table->string('status', 20)->default('completed');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->foreign('athlete_id')->references('athlete_id')->on('athletes')->cascadeOnDelete();
            $table->foreign('training_plan_id')->references('training_plan_id')->on('training_plans')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workout_sessions');
        Schema::dropIfExists('training_logs');
        Schema::dropIfExists('training_plan_exercises');
        Schema::dropIfExists('training_plans');
        Schema::dropIfExists('exercises');
    }
};
