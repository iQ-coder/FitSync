<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Comments on a logged workout, between the athlete and their trainers. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workout_comments', function (Blueprint $table) {
            $table->bigIncrements('comment_id');
            $table->unsignedBigInteger('session_id');
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('content', 1000);
            $table->timestamps();

            $table->foreign('session_id')->references('session_id')->on('workout_sessions')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workout_comments');
    }
};
