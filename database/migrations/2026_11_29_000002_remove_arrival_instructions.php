<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('properties', function (Blueprint $table) {
            $table->dropColumn('arrival_instructions');
        });
        DB::table('bookings')->whereRaw("JSON_CONTAINS_PATH(terms_snapshot, 'one', '$.arrival_instructions')")
            ->update(['terms_snapshot' => DB::raw("JSON_REMOVE(terms_snapshot, '$.arrival_instructions')")]);
    }

    public function down(): void
    {
        Schema::table('properties', function (Blueprint $table) {
            $table->text('arrival_instructions')->nullable();
        });
    }
};
