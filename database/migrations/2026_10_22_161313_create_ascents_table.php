<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('ascents', function (Blueprint $table) {
            $table->id();
            //user, climb, completed, attempts, notes
            $table->foreignId('user_id');
            $table->foreign('climb_id');
            $table->timestamp('completed_on')->nullable();
            $table->integer('attempts')->nullable();
            $table->text('notes')->nullable();


            
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ascents');
    }
};
