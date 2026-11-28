<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('identity_verifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->text('legal_full_name')->nullable();
            $table->text('national_id_encrypted')->nullable();
            $table->char('national_id_hash', 64)->nullable()->unique();
            $table->string('id_front_path');
            $table->string('id_back_path');
            $table->date('document_expires_at')->nullable();
            $table->enum('status', ['pending', 'under_review', 'approved', 'rejected', 'expired', 'revoked'])->default('pending');
            $table->enum('ai_status', ['pending', 'processing', 'passed', 'flagged', 'failed'])->default('pending');
            $table->json('ai_flags')->nullable();
            $table->timestamp('ai_checked_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('rejection_reason')->nullable();
            $table->text('admin_notes')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'status']);
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('identity_verifications');
    }
};
