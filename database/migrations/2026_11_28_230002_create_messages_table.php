<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void
    {
        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sender_id')->constrained('users')->restrictOnDelete();
            $table->uuid('client_message_id');
            $table->foreignId('reply_to_id')->nullable()->constrained('messages')->nullOnDelete();
            $table->text('body')->nullable();
            $table->enum('moderation_status',['pending','allowed','blocked','flagged','failed']);
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['conversation_id','sender_id','client_message_id'],'message_client_unique');
            $table->index(['conversation_id','moderation_status','id'],'message_conversation_status_idx');
        });
    }
    public function down(): void { Schema::dropIfExists('messages'); }
};
