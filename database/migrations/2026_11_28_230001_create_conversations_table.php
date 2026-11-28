<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void
    {
        Schema::create('conversations', function (Blueprint $table) {
            $table->id();
            $table->enum('type',['property','support']);
            $table->foreignId('property_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('participant_one_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('participant_two_id')->constrained('users')->restrictOnDelete();
            $table->char('conversation_key',64)->unique();
            $table->string('subject',150)->nullable();
            $table->enum('status',['open','closed'])->default('open');
            $table->timestamp('last_message_at')->nullable();
            $table->timestamp('participant_one_last_read_at')->nullable();
            $table->timestamp('participant_two_last_read_at')->nullable();
            $table->timestamps();
            $table->index(['participant_one_id','last_message_at']);
            $table->index(['participant_two_id','last_message_at']);
        });
    }
    public function down(): void { Schema::dropIfExists('conversations'); }
};
