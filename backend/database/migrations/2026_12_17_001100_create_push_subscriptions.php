<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Notifications that reach a phone or computer while FitSync is closed (Web Push). */
return new class extends Migration
{
    public function up(): void
    {
        // One row: the key pair that proves to the push services that a message is from this server.
        Schema::create('push_keys', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->string('public_key', 120);
            $table->text('private_key'); // encrypted
            $table->timestamps();
        });

        // One row per browser that turned notifications on.
        Schema::create('push_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            // Signing out or changing the password deletes the token, and this with it.
            // A token that only expired stays, so notifications go on.
            $table->foreignId('token_id')->constrained('personal_access_tokens')->cascadeOnDelete();
            $table->text('endpoint');
            $table->char('endpoint_hash', 64)->unique();
            $table->string('p256dh', 120);
            $table->string('auth', 40);
            $table->timestamps();
        });

        Schema::table('user_notifications', function (Blueprint $table) {
            $table->timestamp('pushed_at')->nullable();
            $table->index(['pushed_at', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('user_notifications', function (Blueprint $table) {
            $table->dropIndex(['pushed_at', 'created_at']);
            $table->dropColumn('pushed_at');
        });
        Schema::dropIfExists('push_subscriptions');
        Schema::dropIfExists('push_keys');
    }
};
