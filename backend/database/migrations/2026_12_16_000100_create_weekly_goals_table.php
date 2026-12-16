<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Training days per week an athlete aims for. One row per change, valid from
 * that week on, so a new goal never rewrites the streak of earlier weeks.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('weekly_goals', function (Blueprint $table) {
            $table->bigIncrements('weekly_goal_id');
            $table->unsignedBigInteger('athlete_id');
            $table->date('from_week'); // Monday
            $table->unsignedTinyInteger('days');
            $table->timestamps();

            $table->foreign('athlete_id')->references('athlete_id')->on('athletes')->cascadeOnDelete();
            $table->unique(['athlete_id', 'from_week']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('weekly_goals');
    }
};
