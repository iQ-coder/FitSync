<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Cancellation rule: how much of a payment went back, and whether the provider moved the session. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            // With status "partially_refunded" the provider keeps amount - refunded_amount.
            $table->decimal('refunded_amount', 10, 2)->default(0);
        });
        DB::table('payments')->where('status', 'refunded')->update(['refunded_amount' => DB::raw('amount')]);

        Schema::table('bookings', function (Blueprint $table) {
            // Set when the provider changes the time: the athlete may then always cancel for free.
            $table->timestamp('moved_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('payments', fn (Blueprint $table) => $table->dropColumn('refunded_amount'));
        Schema::table('bookings', fn (Blueprint $table) => $table->dropColumn('moved_at'));
    }
};
