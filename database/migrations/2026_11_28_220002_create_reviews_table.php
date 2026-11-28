<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void
    {
        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('property_id')->constrained()->restrictOnDelete();
            $table->foreignId('seeker_id')->constrained('users')->restrictOnDelete();
            $table->unsignedTinyInteger('rating');
            foreach (['cleanliness_rating','accuracy_rating','communication_rating','location_rating','value_rating'] as $field) $table->unsignedTinyInteger($field)->nullable();
            $table->text('comment')->nullable();
            $table->text('owner_reply')->nullable();
            $table->timestamp('owner_replied_at')->nullable();
            $table->enum('owner_reply_status',['pending','published','rejected','hidden'])->nullable();
            $table->enum('status',['pending','published','rejected','hidden'])->default('pending');
            $table->enum('moderation_status',['pending','allowed','blocked','flagged'])->default('pending');
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['property_id','status','published_at']);
            $table->index(['status','created_at']);
            $table->index(['seeker_id','created_at']);
        });
    }
    public function down(): void { Schema::dropIfExists('reviews'); }
};
