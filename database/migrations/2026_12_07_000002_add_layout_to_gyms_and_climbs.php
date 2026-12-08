<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gyms', function (Blueprint $table) {
            $table->json('wall_layout')->nullable();
        });

        Schema::table('climbs', function (Blueprint $table) {
            $table->json('layout_position')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('climbs', function (Blueprint $table) {
            $table->dropColumn('layout_position');
        });

        Schema::table('gyms', function (Blueprint $table) {
            $table->dropColumn('wall_layout');
        });
    }
};
