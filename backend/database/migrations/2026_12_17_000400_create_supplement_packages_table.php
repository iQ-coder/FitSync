<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** One row per physical package, each with its own code. The buyer registers it once. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplement_packages', function (Blueprint $table) {
            $table->bigIncrements('package_id');
            $table->unsignedBigInteger('supplement_id');
            $table->string('code', 64)->unique();
            $table->unsignedBigInteger('claimed_by_athlete_id')->nullable();
            $table->dateTime('claimed_at')->nullable();
            // Times somebody else scanned it after it was claimed: a sign of a copied label.
            $table->unsignedInteger('warnings')->default(0);
            $table->timestamps();

            $table->foreign('supplement_id')->references('supplement_id')->on('supplements')->cascadeOnDelete();
            $table->foreign('claimed_by_athlete_id')->references('athlete_id')->on('athletes')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplement_packages');
    }
};
