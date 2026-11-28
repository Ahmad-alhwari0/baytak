<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void
    {
        Schema::create('property_daily_views', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->date('view_date');
            $table->unsignedBigInteger('views_count')->default(0);
            $table->timestamps();
            $table->unique(['property_id','view_date']);
            $table->index('view_date');
        });
    }
    public function down(): void { Schema::dropIfExists('property_daily_views'); }
};
