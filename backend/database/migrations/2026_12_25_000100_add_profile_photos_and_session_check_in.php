<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->string('photo_path')->nullable());
        // When the athlete's QR code was scanned; empty when attendance was only marked by hand.
        Schema::table('bookings', fn (Blueprint $table) => $table->timestamp('checked_in_at')->nullable());
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('photo_path'));
        Schema::table('bookings', fn (Blueprint $table) => $table->dropColumn('checked_in_at'));
    }
};
