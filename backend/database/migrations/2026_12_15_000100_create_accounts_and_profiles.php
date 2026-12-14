<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Accounts: user contact/security fields, the four role profiles,
 * OTP codes (two-factor login), account deletion requests and
 * in-app notifications.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('phone', 30)->nullable()->unique()->after('email');
            $table->string('locale', 5)->default('en')->after('is_active');
            $table->timestamp('password_changed_at')->nullable()->after('password');
        });

        Schema::table('athletes', function (Blueprint $table) {
            $table->date('date_of_birth')->nullable()->after('user_id');
            $table->string('gender', 10)->nullable()->after('date_of_birth');
            // muscle_gain | weight_loss | general_fitness
            $table->string('fitness_goals', 30)->nullable()->after('gender');
            // Sensitive health data: stored AES-256 encrypted (Laravel "encrypted" cast)
            $table->text('medical_conditions')->nullable()->after('fitness_goals');
            $table->string('location', 120)->nullable()->after('medical_conditions');
        });

        Schema::create('trainers', function (Blueprint $table) {
            $table->bigIncrements('trainer_id');
            $table->foreignId('user_id')->unique()->constrained('users')->restrictOnDelete();
            // pending | approved | rejected  (not_submitted until the first upload)
            $table->string('certification_status', 20)->default('not_submitted');
            $table->string('specialization', 120)->nullable();
            $table->string('location', 120)->nullable();
            $table->decimal('session_price', 10, 2)->default(0);
            $table->unsignedSmallInteger('experience_years')->default(0);
            $table->text('bio')->nullable();
            $table->timestamps();
        });

        Schema::table('nutritionists', function (Blueprint $table) {
            $table->string('certification_status', 20)->default('not_submitted')->after('user_id');
            $table->string('specialty', 120)->nullable()->after('certification_status');
            $table->string('location', 120)->nullable()->after('specialty');
            $table->decimal('session_price', 10, 2)->default(0)->after('location');
            $table->unsignedSmallInteger('experience_years')->default(0)->after('session_price');
            $table->text('bio')->nullable()->after('experience_years');
        });

        Schema::create('gym_owners', function (Blueprint $table) {
            $table->bigIncrements('gym_owner_id');
            $table->foreignId('user_id')->unique()->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('otp_codes', function (Blueprint $table) {
            $table->bigIncrements('otp_id');
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('code_hash');
            // login | verify_email
            $table->string('purpose', 30);
            $table->string('destination', 150);
            $table->timestamp('expires_at');
            $table->boolean('is_used')->default(false);
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamps();

            $table->index(['user_id', 'purpose']);
        });

        Schema::create('account_deletion_requests', function (Blueprint $table) {
            $table->bigIncrements('request_id');
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            // pending | approved | rejected
            $table->string('status', 20)->default('pending');
            $table->text('reason')->nullable();
            $table->timestamp('requested_at');
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
        });

        // Named user_notifications so it never collides with Laravel's
        // built-in database-notification table called "notifications".
        Schema::create('user_notifications', function (Blueprint $table) {
            $table->bigIncrements('notification_id');
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('title', 150);
            $table->text('message');
            // booking | payment | plan | verification | message | reminder | system
            $table->string('type', 30)->default('system');
            // Optional deep link for the frontend, e.g. "/bookings"
            $table->string('link', 200)->nullable();
            $table->boolean('is_read')->default(false);
            // sent | failed
            $table->string('delivery_status', 20)->default('sent');
            $table->timestamps();

            $table->index(['user_id', 'is_read']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_notifications');
        Schema::dropIfExists('account_deletion_requests');
        Schema::dropIfExists('otp_codes');
        Schema::dropIfExists('gym_owners');

        Schema::table('nutritionists', function (Blueprint $table) {
            $table->dropColumn([
                'certification_status', 'specialty', 'location',
                'session_price', 'experience_years', 'bio',
            ]);
        });

        Schema::dropIfExists('trainers');

        Schema::table('athletes', function (Blueprint $table) {
            $table->dropColumn([
                'date_of_birth', 'gender', 'fitness_goals', 'medical_conditions', 'location',
            ]);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['phone']);
            $table->dropColumn(['phone', 'locale', 'password_changed_at']);
        });
    }
};
