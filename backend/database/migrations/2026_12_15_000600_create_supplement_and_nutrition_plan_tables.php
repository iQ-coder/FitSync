<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Supplement QR verification, plus the extra nutrition-plan fields
 * nutritionists need to build weekly/monthly plans.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('distributors', function (Blueprint $table) {
            $table->bigIncrements('distributor_id');
            $table->string('name', 150);
            $table->string('contact_info', 255)->nullable();
            // pending | approved | rejected
            $table->string('approval_status', 20)->default('pending');
            $table->timestamps();
        });

        Schema::create('supplements', function (Blueprint $table) {
            $table->bigIncrements('supplement_id');
            $table->unsignedBigInteger('distributor_id');
            $table->foreignId('registered_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name', 150);
            $table->string('brand', 100)->nullable();
            $table->string('category', 60)->nullable();
            $table->string('batch_number', 60)->nullable();
            // Random, unguessable code printed as the QR on the package
            $table->string('qr_code', 64)->unique();
            $table->date('expiry_date');
            $table->timestamps();

            $table->foreign('distributor_id')->references('distributor_id')->on('distributors')->restrictOnDelete();
        });

        Schema::create('supplement_scans', function (Blueprint $table) {
            $table->bigIncrements('scan_id');
            $table->unsignedBigInteger('athlete_id');
            $table->unsignedBigInteger('supplement_id')->nullable();
            $table->string('scanned_code', 255);
            $table->dateTime('scan_date');
            // authentic | expired | unverified_distributor | unknown
            $table->string('verification_result', 30);
            $table->timestamps();

            $table->foreign('athlete_id')->references('athlete_id')->on('athletes')->cascadeOnDelete();
            $table->foreign('supplement_id')->references('supplement_id')->on('supplements')->nullOnDelete();
        });

        Schema::table('nutrition_plans', function (Blueprint $table) {
            $table->text('description')->nullable()->after('title');
            // {"protein_g": 150, "carbs_g": 250, "fat_g": 70}
            $table->json('macros_target')->nullable()->after('daily_calories_target');
            $table->decimal('price', 10, 2)->nullable()->after('macros_target');
            // weekly | monthly
            $table->string('plan_duration_type', 10)->default('weekly')->after('price');
        });

        Schema::table('meals', function (Blueprint $table) {
            $table->decimal('protein_g', 8, 2)->nullable()->after('calories');
            $table->decimal('carbs_g', 8, 2)->nullable()->after('protein_g');
            $table->decimal('fats_g', 8, 2)->nullable()->after('carbs_g');
            $table->time('scheduled_time')->nullable()->after('fats_g');
        });

        Schema::create('nutrition_plan_supplements', function (Blueprint $table) {
            $table->unsignedBigInteger('nutrition_plan_id');
            $table->unsignedBigInteger('supplement_id');
            $table->string('dosage', 60);
            $table->string('frequency', 60);
            // e.g. "after workout", "08:00"
            $table->string('timing', 60)->nullable();
            $table->timestamps();

            $table->primary(['nutrition_plan_id', 'supplement_id']);
            $table->foreign('nutrition_plan_id')->references('nutrition_plan_id')->on('nutrition_plans')->cascadeOnDelete();
            $table->foreign('supplement_id')->references('supplement_id')->on('supplements')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nutrition_plan_supplements');

        Schema::table('meals', function (Blueprint $table) {
            $table->dropColumn(['protein_g', 'carbs_g', 'fats_g', 'scheduled_time']);
        });

        Schema::table('nutrition_plans', function (Blueprint $table) {
            $table->dropColumn(['description', 'macros_target', 'price', 'plan_duration_type']);
        });

        Schema::dropIfExists('supplement_scans');
        Schema::dropIfExists('supplements');
        Schema::dropIfExists('distributors');
    }
};
