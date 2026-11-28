<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void
    {
        Schema::create('saved_searches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name',100);
            $table->enum('search_type',['manual','ai']);
            $table->text('original_query')->nullable();
            $table->foreignId('location_id')->nullable()->constrained()->nullOnDelete();
            $table->string('property_type',30)->nullable();
            $table->string('rental_period',20)->nullable();
            $table->decimal('min_price',12,3)->nullable();
            $table->decimal('max_price',12,3)->nullable();
            $table->decimal('latitude',10,7)->nullable();
            $table->decimal('longitude',10,7)->nullable();
            $table->decimal('radius_km',6,2)->nullable();
            $table->json('filters');
            $table->char('filters_hash',64);
            $table->unsignedTinyInteger('minimum_match_score')->default(75);
            $table->boolean('alerts_enabled')->default(true);
            $table->boolean('price_drop_alert_enabled')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_matched_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id','filters_hash']);
            $table->index(['is_active','alerts_enabled','id']);
        });
    }
    public function down(): void { Schema::dropIfExists('saved_searches'); }
};
