<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Certificate verification for trainers and nutritionists
 * (use case "Submit & Review Certificate").
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('verification_requests', function (Blueprint $table) {
            $table->bigIncrements('request_id');

            // Exactly one of these two is set.
            $table->unsignedBigInteger('trainer_id')->nullable();
            $table->unsignedBigInteger('nutritionist_id')->nullable();

            $table->foreignId('reviewed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedTinyInteger('attempt_number')->default(1);
            // pending | approved | rejected
            $table->string('status', 20)->default('pending');
            $table->text('rejection_reason')->nullable();
            $table->timestamp('submitted_at');
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->foreign('trainer_id')->references('trainer_id')->on('trainers')->cascadeOnDelete();
            $table->foreign('nutritionist_id')->references('nutritionist_id')->on('nutritionists')->cascadeOnDelete();
            $table->index('status');
        });

        Schema::create('verification_documents', function (Blueprint $table) {
            $table->bigIncrements('document_id');
            $table->unsignedBigInteger('request_id');
            // certificate | license | id_card | other
            $table->string('document_type', 30);
            // Path on the private "local" disk; never served publicly
            $table->string('file_url');
            $table->string('file_type', 10);
            $table->string('original_name', 200);
            $table->timestamp('uploaded_at');
            $table->timestamps();

            $table->foreign('request_id')->references('request_id')->on('verification_requests')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('verification_documents');
        Schema::dropIfExists('verification_requests');
    }
};
