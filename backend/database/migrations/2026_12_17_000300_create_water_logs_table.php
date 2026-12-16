<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Water per athlete and day, so every device shows the same number. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('water_logs', function (Blueprint $table) {
            $table->bigIncrements('water_log_id');
            $table->unsignedBigInteger('athlete_id');
            $table->date('date');
            $table->unsignedInteger('ml')->default(0);
            $table->timestamps();

            $table->foreign('athlete_id')->references('athlete_id')->on('athletes')->cascadeOnDelete();
            $table->unique(['athlete_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('water_logs');
    }
};
