<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * In-app messaging between athletes and providers, and smart reminders
 * for workouts, meals and supplement doses.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('messages', function (Blueprint $table) {
            $table->bigIncrements('message_id');
            $table->foreignId('sender_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('receiver_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedBigInteger('booking_id')->nullable();
            $table->text('content');
            $table->dateTime('sent_at');
            $table->boolean('is_read')->default(false);
            $table->timestamps();

            $table->foreign('booking_id')->references('booking_id')->on('bookings')->nullOnDelete();
            $table->index(['sender_id', 'receiver_id']);
            $table->index(['receiver_id', 'is_read']);
        });

        Schema::create('reminders', function (Blueprint $table) {
            $table->bigIncrements('reminder_id');
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedBigInteger('training_plan_id')->nullable();
            $table->unsignedBigInteger('supplement_id')->nullable();
            $table->unsignedBigInteger('nutrition_plan_id')->nullable();
            $table->string('title', 150);
            // workout | supplement | meal | custom
            $table->string('reminder_type', 20);
            // Wall-clock time in the platform timezone (config fitsync.timezone)
            $table->time('remind_time');
            // once | daily | weekly
            $table->string('recurrence', 10)->default('daily');
            // Used when recurrence = once
            $table->date('remind_date')->nullable();
            // Used when recurrence = weekly (ISO 1 = Monday ... 7 = Sunday)
            $table->unsignedTinyInteger('day_of_week')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_sent_at')->nullable();
            $table->timestamps();

            $table->foreign('training_plan_id')->references('training_plan_id')->on('training_plans')->cascadeOnDelete();
            $table->foreign('supplement_id')->references('supplement_id')->on('supplements')->nullOnDelete();
            $table->foreign('nutrition_plan_id')->references('nutrition_plan_id')->on('nutrition_plans')->cascadeOnDelete();
            $table->index(['is_active', 'remind_time']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reminders');
        Schema::dropIfExists('messages');
    }
};
