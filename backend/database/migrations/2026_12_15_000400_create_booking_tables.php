<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Availability slots, bookings, payments, invoices, reviews,
 * gym attendance and the athlete <-> provider relationships.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('availability_slots', function (Blueprint $table) {
            $table->bigIncrements('slot_id');

            // Exactly one provider is set.
            $table->unsignedBigInteger('trainer_id')->nullable();
            $table->unsignedBigInteger('nutritionist_id')->nullable();
            $table->unsignedBigInteger('gym_id')->nullable();

            $table->dateTime('start_time');
            $table->dateTime('end_time');
            // in_person | online
            $table->string('session_mode', 20)->default('in_person');
            $table->unsignedInteger('capacity')->default(1);
            $table->unsignedInteger('booked_count')->default(0);
            // Overrides the provider's default price when set
            $table->decimal('price', 10, 2)->nullable();
            // open | cancelled
            $table->string('status', 20)->default('open');
            $table->timestamps();

            $table->foreign('trainer_id')->references('trainer_id')->on('trainers')->cascadeOnDelete();
            $table->foreign('nutritionist_id')->references('nutritionist_id')->on('nutritionists')->cascadeOnDelete();
            $table->foreign('gym_id')->references('gym_id')->on('gyms')->cascadeOnDelete();
            $table->index(['status', 'start_time']);
        });

        Schema::create('bookings', function (Blueprint $table) {
            $table->bigIncrements('booking_id');
            $table->unsignedBigInteger('athlete_id');
            $table->unsignedBigInteger('slot_id');
            $table->unsignedBigInteger('trainer_id')->nullable();
            $table->unsignedBigInteger('nutritionist_id')->nullable();
            $table->unsignedBigInteger('gym_id')->nullable();

            // training | consultation | gym_session
            $table->string('session_type', 20);
            // in_person | online
            $table->string('session_mode', 20);
            $table->dateTime('scheduled_at');
            $table->dateTime('ends_at');
            $table->decimal('price', 10, 2);

            // Video session (online bookings)
            $table->string('meeting_link')->nullable();
            $table->boolean('fallback_to_chat')->default(false);
            $table->timestamp('started_at')->nullable();

            // pending | confirmed | rejected | cancelled | completed
            $table->string('status', 20)->default('pending');
            $table->string('cancel_reason', 255)->nullable();
            $table->timestamps();

            $table->foreign('athlete_id')->references('athlete_id')->on('athletes')->restrictOnDelete();
            $table->foreign('slot_id')->references('slot_id')->on('availability_slots')->restrictOnDelete();
            $table->foreign('trainer_id')->references('trainer_id')->on('trainers')->nullOnDelete();
            $table->foreign('nutritionist_id')->references('nutritionist_id')->on('nutritionists')->nullOnDelete();
            $table->foreign('gym_id')->references('gym_id')->on('gyms')->nullOnDelete();
            $table->index(['athlete_id', 'status']);
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->bigIncrements('payment_id');
            $table->unsignedBigInteger('athlete_id');
            // A payment belongs to a booking OR a gym membership.
            $table->unsignedBigInteger('booking_id')->nullable()->unique();
            $table->unsignedBigInteger('membership_id')->nullable()->unique();
            $table->foreignId('confirmed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->decimal('amount', 10, 2);
            // card | cash
            $table->string('method', 10);
            // pending | paid | failed | refunded | cancelled
            $table->string('status', 20)->default('pending');
            $table->string('transaction_id', 64)->nullable()->unique();
            // Only the last 4 digits are kept; the card number is never stored.
            $table->string('card_last4', 4)->nullable();
            $table->string('card_brand', 20)->nullable();
            $table->timestamp('payment_date')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();

            $table->foreign('athlete_id')->references('athlete_id')->on('athletes')->restrictOnDelete();
            $table->foreign('booking_id')->references('booking_id')->on('bookings')->cascadeOnDelete();
            $table->foreign('membership_id')->references('membership_id')->on('gym_memberships')->cascadeOnDelete();
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->bigIncrements('invoice_id');
            $table->unsignedBigInteger('payment_id')->unique();
            $table->string('invoice_number', 30)->unique();
            $table->decimal('amount', 10, 2);
            $table->timestamp('issued_at');
            $table->timestamps();

            $table->foreign('payment_id')->references('payment_id')->on('payments')->cascadeOnDelete();
        });

        Schema::create('reviews', function (Blueprint $table) {
            $table->bigIncrements('review_id');
            $table->unsignedBigInteger('athlete_id');
            $table->unsignedBigInteger('booking_id')->unique();
            $table->unsignedBigInteger('trainer_id')->nullable();
            $table->unsignedBigInteger('nutritionist_id')->nullable();
            $table->unsignedBigInteger('gym_id')->nullable();
            $table->unsignedTinyInteger('rating');
            $table->text('comment')->nullable();
            $table->timestamps();

            $table->foreign('athlete_id')->references('athlete_id')->on('athletes')->restrictOnDelete();
            $table->foreign('booking_id')->references('booking_id')->on('bookings')->cascadeOnDelete();
            $table->foreign('trainer_id')->references('trainer_id')->on('trainers')->cascadeOnDelete();
            $table->foreign('nutritionist_id')->references('nutritionist_id')->on('nutritionists')->cascadeOnDelete();
            $table->foreign('gym_id')->references('gym_id')->on('gyms')->cascadeOnDelete();
        });

        Schema::create('gym_attendances', function (Blueprint $table) {
            $table->bigIncrements('attendance_id');
            $table->unsignedBigInteger('gym_id');
            $table->unsignedBigInteger('athlete_id');
            $table->unsignedBigInteger('booking_id')->nullable();
            $table->unsignedBigInteger('membership_id')->nullable();
            $table->dateTime('check_in_time');
            $table->timestamps();

            $table->foreign('gym_id')->references('gym_id')->on('gyms')->cascadeOnDelete();
            $table->foreign('athlete_id')->references('athlete_id')->on('athletes')->restrictOnDelete();
            $table->foreign('booking_id')->references('booking_id')->on('bookings')->nullOnDelete();
            $table->foreign('membership_id')->references('membership_id')->on('gym_memberships')->nullOnDelete();
            $table->index(['gym_id', 'check_in_time']);
        });

        Schema::create('athlete_trainers', function (Blueprint $table) {
            $table->unsignedBigInteger('athlete_id');
            $table->unsignedBigInteger('trainer_id');
            $table->date('start_date');
            // pending | active | declined | ended
            $table->string('status', 20)->default('active');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->primary(['athlete_id', 'trainer_id']);
            $table->foreign('athlete_id')->references('athlete_id')->on('athletes')->cascadeOnDelete();
            $table->foreign('trainer_id')->references('trainer_id')->on('trainers')->cascadeOnDelete();
        });

        Schema::create('athlete_nutritionists', function (Blueprint $table) {
            $table->unsignedBigInteger('athlete_id');
            $table->unsignedBigInteger('nutritionist_id');
            $table->date('start_date');
            // pending | active | declined | ended
            $table->string('status', 20)->default('active');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->primary(['athlete_id', 'nutritionist_id']);
            $table->foreign('athlete_id')->references('athlete_id')->on('athletes')->cascadeOnDelete();
            $table->foreign('nutritionist_id')->references('nutritionist_id')->on('nutritionists')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('athlete_nutritionists');
        Schema::dropIfExists('athlete_trainers');
        Schema::dropIfExists('gym_attendances');
        Schema::dropIfExists('reviews');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('bookings');
        Schema::dropIfExists('availability_slots');
    }
};
