<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** VIP memberships, and lower class prices for a gym's own members. */
return new class extends Migration
{
    public function up(): void
    {
        // Empty: this gym sells no VIP membership.
        Schema::table('gyms', fn (Blueprint $table) => $table->decimal('vip_monthly_price', 10, 2)->nullable());

        Schema::table('gym_memberships', function (Blueprint $table) {
            // standard | vip
            $table->string('tier', 10)->default('standard');
            // The standard membership this VIP one replaced (its status is then "upgraded").
            $table->unsignedBigInteger('upgraded_from')->nullable();
        });

        // Empty: members pay the normal price. 0: free for members.
        Schema::table('availability_slots', fn (Blueprint $table) => $table->decimal('member_price', 10, 2)->nullable());

        // member | vip: why the athlete paid less than the normal price
        Schema::table('bookings', fn (Blueprint $table) => $table->string('price_type', 10)->nullable());
    }

    public function down(): void
    {
        Schema::table('gyms', fn (Blueprint $table) => $table->dropColumn('vip_monthly_price'));
        Schema::table('gym_memberships', fn (Blueprint $table) => $table->dropColumn(['tier', 'upgraded_from']));
        Schema::table('availability_slots', fn (Blueprint $table) => $table->dropColumn('member_price'));
        Schema::table('bookings', fn (Blueprint $table) => $table->dropColumn('price_type'));
    }
};
