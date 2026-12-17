<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Athletes waiting for a seat in a full session, in the order they joined. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('slot_waitlist', function (Blueprint $table) {
            $table->bigIncrements('waitlist_id');
            $table->unsignedBigInteger('slot_id');
            $table->unsignedBigInteger('athlete_id');
            // waiting | offered | booked | left | expired | closed
            $table->string('status', 20)->default('waiting');
            // While offered, one seat is held (counted in booked_count) until this time.
            $table->dateTime('offer_expires_at')->nullable();
            $table->timestamps();

            $table->foreign('slot_id')->references('slot_id')->on('availability_slots')->cascadeOnDelete();
            $table->foreign('athlete_id')->references('athlete_id')->on('athletes')->cascadeOnDelete();
            $table->index(['slot_id', 'status']);
            $table->index(['status', 'offer_expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('slot_waitlist');
    }
};
