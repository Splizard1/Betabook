<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ascents', function (Blueprint $table) {
            // Existing entries were recorded as completed climbs.
            $table->boolean('sent')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('ascents', function (Blueprint $table) {
            $table->dropColumn('sent');
        });
    }
};
