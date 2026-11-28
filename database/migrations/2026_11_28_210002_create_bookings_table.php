<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void
    {
        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->string('booking_reference',40)->unique();
            $table->foreignId('property_id')->constrained()->restrictOnDelete();
            $table->foreignId('property_price_id')->constrained()->restrictOnDelete();
            $table->foreignId('seeker_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('owner_id')->constrained('users')->restrictOnDelete();
            $table->enum('rental_period',['daily','weekly','monthly','yearly']);
            $table->unsignedSmallInteger('duration');
            $table->date('start_date');
            $table->date('end_date');
            $table->dateTime('check_in_at');
            $table->dateTime('check_out_at');
            $table->unsignedSmallInteger('guests_count');
            foreach (['unit_price','subtotal','owner_discount_amount','platform_discount_amount','total_amount','commission_amount','owner_amount','refund_amount'] as $field) $table->decimal($field,12,3)->default(0);
            $table->decimal('commission_rate',5,2);
            $table->enum('status',['pending','awaiting_payment','confirmed','in_progress','completed','rejected','cancelled','expired'])->default('pending');
            $table->json('terms_snapshot');
            $table->text('seeker_notes')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->enum('cancellation_status',['pending','approved','rejected'])->nullable();
            $table->foreignId('cancellation_requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('cancellation_requested_at')->nullable();
            $table->foreignId('cancellation_reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('cancellation_reviewed_at')->nullable();
            $table->text('admin_notes')->nullable();
            foreach (['expires_at','approved_at','confirmed_at','completed_at','cancelled_at'] as $field) $table->dateTime($field)->nullable();
            $table->timestamps();
            $table->index(['property_id','status','start_date','end_date'],'booking_availability_idx');
            $table->index(['status','expires_at']);
            $table->index(['status','check_in_at']);
            $table->index(['status','check_out_at']);
            $table->index(['owner_id','status']);
            $table->index(['seeker_id','status']);
        });
    }
    public function down(): void { Schema::dropIfExists('bookings'); }
};
