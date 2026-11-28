<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void
    {
        Schema::create('availability_blocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->date('start_date');
            $table->date('end_date');
            $table->enum('reason',['maintenance','personal_use','unavailable','other']);
            $table->string('notes',500)->nullable();
            $table->timestamps();
            $table->index(['property_id','start_date','end_date']);
        });
    }
    public function down(): void { Schema::dropIfExists('availability_blocks'); }
};
