<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('property_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->cascadeOnDelete();
            $table->enum('rental_period', ['daily', 'weekly', 'monthly', 'yearly']);
            $table->decimal('price', 12, 3);
            $table->unsignedSmallInteger('min_duration')->default(1);
            $table->unsignedSmallInteger('max_duration')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['property_id', 'rental_period']);
            $table->index(['rental_period', 'is_active', 'price']);
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('property_prices');
    }
};
