<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type',100);
            $table->string('title',200);
            $table->text('body');
            $table->json('data')->nullable();
            $table->string('deduplication_key',150)->nullable();
            $table->enum('email_status',['not_required','pending','sent','failed'])->default('not_required');
            $table->timestamp('email_sent_at')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id','deduplication_key'],'notice_user_dedup_unique');
            $table->index(['user_id','read_at','created_at']);
        });
    }
    public function down(): void { Schema::dropIfExists('notifications'); }
};
