<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gym_owners', function (Blueprint $table): void {
            $table->foreignId('gym_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->primary(['gym_id', 'user_id']);
            $table->index('user_id');
        });

        DB::table('gym_owners')->insertUsing(
            ['gym_id', 'user_id', 'created_at', 'updated_at'],
            DB::table('gyms')->whereNotNull('owner_id')->select('id', 'owner_id', 'created_at', 'updated_at'),
        );

        Schema::table('gyms', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('owner_id');
        });
    }

    public function down(): void
    {
        Schema::table('gyms', function (Blueprint $table): void {
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
        });

        DB::table('gyms')->update([
            'owner_id' => DB::table('gym_owners')->select('user_id')->whereColumn('gym_id', 'gyms.id')
                ->orderBy('created_at')->orderBy('user_id')->limit(1),
        ]);

        Schema::dropIfExists('gym_owners');
    }
};
