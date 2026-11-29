<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Do not silently modify existing phone numbers during a migration.
        if (DB::table('users')->whereNotNull('phone')
            ->whereRaw("phone NOT REGEXP '^[+]9627[0-9]{8}$'")->exists()) {
            throw new RuntimeException('Normalize existing phone numbers before adding the unique index.');
        }

        Schema::table('users', function (Blueprint $table) {
            $table->unique('phone');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['phone']);
        });
    }
};
