<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A slot with a title is a class: it shows on the weekly class timetable. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('availability_slots', function (Blueprint $table) {
            $table->string('title', 80)->nullable();
            $table->string('class_type', 30)->nullable();
            // all | beginner | intermediate | advanced
            $table->string('level', 20)->nullable();
            $table->string('description', 500)->nullable();
            $table->string('room', 60)->nullable();
            $table->string('what_to_bring', 150)->nullable();
            // Who teaches a gym's class. Empty for a trainer's own classes.
            $table->unsignedBigInteger('coach_trainer_id')->nullable();

            $table->foreign('coach_trainer_id')->references('trainer_id')->on('trainers')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('availability_slots', function (Blueprint $table) {
            $table->dropForeign(['coach_trainer_id']);
            $table->dropColumn(['title', 'class_type', 'level', 'description', 'room', 'what_to_bring', 'coach_trainer_id']);
        });
    }
};
