<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void
    {
        Schema::create('payouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('owner_id')->constrained('users')->restrictOnDelete();
            $table->string('payout_reference',40)->unique();
            foreach (['gross_amount','commission_amount','refund_amount','net_amount'] as $field) $table->decimal($field,12,3)->default(0);
            $table->char('currency',3)->default('JOD');
            $table->enum('payout_method',['mock','bank_transfer','wallet'])->default('mock');
            $table->string('provider_reference',100)->nullable()->unique();
            $table->enum('status',['pending','available','processing','paid','failed','on_hold','cancelled'])->default('pending');
            $table->dateTime('available_at');
            $table->foreignId('processed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('processed_at')->nullable();
            $table->string('failure_reason')->nullable();
            $table->timestamps();
            $table->index(['status','available_at']);
            $table->index(['owner_id','status']);
        });
    }
    public function down(): void { Schema::dropIfExists('payouts'); }
};
