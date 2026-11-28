<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void
    {
        Schema::create('moderation_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('moderatable_type',50);
            $table->unsignedBigInteger('moderatable_id');
            $table->enum('source',['regex','ai','admin']);
            $table->enum('decision',['allow','block','review','error']);
            $table->string('category',100)->nullable();
            $table->string('reason',250)->nullable();
            $table->string('model_name',100)->nullable();
            $table->enum('review_status',['not_required','pending','resolved'])->default('not_required');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->index(['review_status','id']);
            $table->index(['moderatable_type','moderatable_id']);
        });
    }
    public function down(): void { Schema::dropIfExists('moderation_logs'); }
};
