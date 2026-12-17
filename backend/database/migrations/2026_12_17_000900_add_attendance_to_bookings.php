<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Did the athlete come to the session they booked? */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            // attended | missed; empty until somebody marks it
            $table->string('attendance', 10)->nullable();
            $table->timestamp('attendance_marked_at')->nullable();
        });

        // Until now a session was only completed when it took place.
        DB::table('bookings')->where('status', 'completed')
            ->update(['attendance' => 'attended', 'attendance_marked_at' => DB::raw('updated_at')]);
    }

    public function down(): void
    {
        Schema::table('bookings', fn (Blueprint $table) => $table->dropColumn(['attendance', 'attendance_marked_at']));
    }
};
