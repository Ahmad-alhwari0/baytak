<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('parent_payment_id')->nullable()->constrained('payments')->restrictOnDelete();
            $table->string('payment_reference',40)->unique();
            $table->enum('transaction_type',['payment','refund']);
            $table->enum('payment_method',['card','wallet']);
            $table->string('provider',30)->default('mock');
            $table->string('provider_transaction_id',100)->nullable();
            $table->string('idempotency_key',100)->unique();
            $table->decimal('amount',12,3);
            $table->char('currency',3)->default('JOD');
            $table->enum('status',['pending','processing','succeeded','failed','cancelled'])->default('pending');
            $table->string('failure_reason')->nullable();
            $table->json('metadata')->nullable();
            $table->foreignId('processed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('processed_at')->nullable();
            $table->timestamps();
            $table->unique(['provider','provider_transaction_id']);
            $table->index(['booking_id','transaction_type','status']);
        });
    }
    public function down(): void { Schema::dropIfExists('payments'); }
};
