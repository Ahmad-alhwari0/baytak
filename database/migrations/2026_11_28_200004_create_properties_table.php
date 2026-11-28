<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('properties', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('location_id')->nullable()->constrained('locations')->restrictOnDelete();
            $table->string('title', 150)->nullable();
            $table->text('description')->nullable();
            $table->enum('property_type', ['apartment', 'farm', 'chalet', 'office', 'student_apartment']);
            $table->enum('furnishing_status', ['furnished', 'unfurnished', 'semi_furnished'])->nullable();
            $table->decimal('area', 10, 2)->nullable();
            $table->unsignedSmallInteger('bedrooms')->nullable();
            $table->unsignedSmallInteger('bathrooms')->nullable();
            $table->unsignedSmallInteger('living_rooms')->nullable();
            $table->smallInteger('floor_number')->nullable();
            $table->unsignedSmallInteger('max_guests')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('address_details', 500)->nullable();
            $table->text('arrival_instructions')->nullable();
            $table->text('house_rules')->nullable();
            $table->text('included_services')->nullable();
            $table->time('check_in_time')->default('14:00:00');
            $table->time('check_out_time')->default('11:00:00');
            $table->enum('status', ['draft', 'pending_review', 'published', 'rejected', 'unpublished', 'suspended', 'archived'])->default('draft');
            $table->text('rejection_reason')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->decimal('average_rating', 3, 2)->nullable();
            $table->unsignedInteger('reviews_count')->default(0);
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['status', 'property_type', 'location_id']);
            $table->index(['owner_id', 'status']);
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('properties');
    }
};
