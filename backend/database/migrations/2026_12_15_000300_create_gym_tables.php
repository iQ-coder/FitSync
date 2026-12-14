<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Gym management: gyms, their trainers, memberships, equipment and
 * maintenance schedules.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gyms', function (Blueprint $table) {
            $table->bigIncrements('gym_id');
            $table->unsignedBigInteger('gym_owner_id');
            $table->string('name', 150);
            $table->text('description')->nullable();
            $table->string('location', 150);
            $table->unsignedInteger('capacity')->default(50);
            // Price of one drop-in gym session booked through the platform
            $table->decimal('session_price', 10, 2)->default(0);
            // Price of one month of membership
            $table->decimal('monthly_price', 10, 2)->default(0);
            $table->string('opening_hours', 100)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->foreign('gym_owner_id')->references('gym_owner_id')->on('gym_owners')->restrictOnDelete();
        });

        Schema::create('gym_trainers', function (Blueprint $table) {
            $table->unsignedBigInteger('gym_id');
            $table->unsignedBigInteger('trainer_id');
            $table->date('hire_date');
            // full_time | part_time | freelance
            $table->string('employment_type', 20)->default('full_time');
            // active | inactive
            $table->string('status', 20)->default('active');
            $table->timestamps();

            $table->primary(['gym_id', 'trainer_id']);
            $table->foreign('gym_id')->references('gym_id')->on('gyms')->cascadeOnDelete();
            $table->foreign('trainer_id')->references('trainer_id')->on('trainers')->cascadeOnDelete();
        });

        Schema::create('gym_memberships', function (Blueprint $table) {
            $table->bigIncrements('membership_id');
            $table->unsignedBigInteger('athlete_id');
            $table->unsignedBigInteger('gym_id');
            // monthly | quarterly | yearly
            $table->string('membership_type', 20);
            $table->decimal('price', 10, 2);
            $table->date('start_date');
            $table->date('end_date');
            // pending | active | cancelled | expired
            $table->string('status', 20)->default('active');
            $table->timestamps();

            $table->foreign('athlete_id')->references('athlete_id')->on('athletes')->restrictOnDelete();
            $table->foreign('gym_id')->references('gym_id')->on('gyms')->restrictOnDelete();
            $table->index(['athlete_id', 'gym_id', 'status']);
        });

        Schema::create('equipment', function (Blueprint $table) {
            $table->bigIncrements('equipment_id');
            $table->unsignedBigInteger('gym_id');
            $table->string('name', 120);
            $table->string('type', 60)->nullable();
            // operational | maintenance | out_of_order
            $table->string('status', 20)->default('operational');
            $table->timestamps();

            $table->foreign('gym_id')->references('gym_id')->on('gyms')->cascadeOnDelete();
        });

        Schema::create('maintenance_schedules', function (Blueprint $table) {
            $table->bigIncrements('maintenance_id');
            $table->unsignedBigInteger('equipment_id');
            $table->date('scheduled_date');
            // scheduled | done | cancelled
            $table->string('status', 20)->default('scheduled');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->foreign('equipment_id')->references('equipment_id')->on('equipment')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('maintenance_schedules');
        Schema::dropIfExists('equipment');
        Schema::dropIfExists('gym_memberships');
        Schema::dropIfExists('gym_trainers');
        Schema::dropIfExists('gyms');
    }
};
