<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void
    {
        Schema::create('discount_redemptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('discount_id')->constrained()->restrictOnDelete();
            $table->foreignId('booking_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->decimal('amount',12,3);
            $table->enum('status',['reserved','redeemed','released'])->default('reserved');
            $table->dateTime('reserved_at');
            $table->dateTime('redeemed_at')->nullable();
            $table->dateTime('released_at')->nullable();
            $table->timestamps();
            $table->index(['discount_id','status','user_id'],'discount_redemption_usage_idx');
        });
    }
    public function down(): void { Schema::dropIfExists('discount_redemptions'); }
};
