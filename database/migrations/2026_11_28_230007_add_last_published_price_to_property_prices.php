<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void
    {
        Schema::table('property_prices',fn (Blueprint $table)=>$table->decimal('last_published_price',12,3)->nullable());
        DB::table('property_prices')->where('is_active',true)->whereIn('property_id',DB::table('properties')->where('status','published')->select('id'))->update(['last_published_price'=>DB::raw('price')]);
    }
    public function down(): void { Schema::table('property_prices',fn (Blueprint $table)=>$table->dropColumn('last_published_price')); }
};
