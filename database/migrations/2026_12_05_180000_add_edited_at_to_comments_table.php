<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('comments', function (Blueprint $table): void {
            $table->timestamp('edited_at')->nullable();
        });

        DB::table('comments')
            ->whereColumn('updated_at', '>', 'created_at')
            ->update(['edited_at' => DB::raw('updated_at')]);
    }

    public function down(): void
    {
        Schema::table('comments', function (Blueprint $table): void {
            $table->dropColumn('edited_at');
        });
    }
};
