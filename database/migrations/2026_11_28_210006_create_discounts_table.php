<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void
    {
        Schema::create('discounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('property_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('name',100);
            $table->string('code',40)->nullable()->unique();
            $table->enum('funded_by',['owner','platform']);
            $table->enum('scope',['property','owner_properties','platform']);
            $table->enum('discount_type',['percentage','fixed']);
            $table->decimal('value',12,3);
            $table->decimal('minimum_amount',12,3)->nullable();
            $table->decimal('maximum_discount',12,3)->nullable();
            $table->enum('rental_period',['daily','weekly','monthly','yearly'])->nullable();
            $table->boolean('first_booking_only')->default(false);
            $table->unsignedInteger('usage_limit')->nullable();
            $table->unsignedInteger('per_user_limit')->nullable();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['is_active','starts_at','ends_at']);
            $table->index(['property_id','is_active']);
        });
    }
    public function down(): void { Schema::dropIfExists('discounts'); }
};
