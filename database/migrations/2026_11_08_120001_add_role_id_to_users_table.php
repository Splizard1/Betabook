<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The default role must exist before existing users receive the foreign key.
        $climberId = DB::table('roles')->where('name', 'climber')->value('id');

        if ($climberId === null) {
            $climberId = DB::table('roles')->insertGetId([
                'name' => 'climber',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        Schema::table('users', function (Blueprint $table) use ($climberId) {
            $table->foreignId('role_id')->default($climberId);
            $table->foreign('role_id')->references('id')->on('roles')->onDelete('restrict');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['role_id']);
            $table->dropColumn('role_id');
        });
    }
};
