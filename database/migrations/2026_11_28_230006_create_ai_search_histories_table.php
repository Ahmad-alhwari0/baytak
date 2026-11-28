<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void
    {
        Schema::create('ai_search_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('original_query');
            $table->json('parsed_filters')->nullable();
            $table->unsignedInteger('results_count')->nullable();
            $table->string('model_name',100);
            $table->enum('status',['pending','completed','failed']);
            $table->unsignedInteger('processing_time_ms')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['user_id','id']);
        });
    }
    public function down(): void { Schema::dropIfExists('ai_search_histories'); }
};
