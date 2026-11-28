<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('property_verifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->restrictOnDelete();
            $table->foreignId('submitted_by')->constrained('users')->restrictOnDelete();
            $table->enum('document_type', ['title_deed', 'power_of_attorney']);
            $table->text('document_number_encrypted')->nullable();
            $table->char('document_number_hash', 64)->nullable()->index();
            $table->string('document_path');
            $table->char('document_hash', 64)->index();
            $table->json('supporting_documents')->nullable();
            $table->enum('status', ['pending', 'under_review', 'approved', 'rejected', 'expired', 'revoked'])->default('pending');
            $table->enum('ai_status', ['pending', 'processing', 'passed', 'flagged', 'failed'])->default('pending');
            $table->json('ai_flags')->nullable();
            $table->timestamp('ai_checked_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('rejection_reason')->nullable();
            $table->text('admin_notes')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->date('expires_at')->nullable();
            $table->timestamps();
            $table->index(['property_id', 'status']);
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('property_verifications');
    }
};
