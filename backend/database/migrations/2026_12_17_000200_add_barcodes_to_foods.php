<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Packaged foods found by barcode (shared), and foods an athlete typed in
 * from a label (only theirs).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('foods', function (Blueprint $table) {
            $table->string('barcode', 13)->nullable()->index();
            $table->unsignedBigInteger('created_by_athlete_id')->nullable();
            $table->foreign('created_by_athlete_id')->references('athlete_id')->on('athletes')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('foods', function (Blueprint $table) {
            $table->dropForeign(['created_by_athlete_id']);
            $table->dropIndex(['barcode']);
            $table->dropColumn(['barcode', 'created_by_athlete_id']);
        });
    }
};
