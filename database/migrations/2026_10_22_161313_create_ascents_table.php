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

        // An ascent has a user, a climb, a date of completion, optional attemots count and optional note.
        Schema::create('ascents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id');
            $table->foreignId('climb_id');
            $table->date('completed_on')->nullable();
            $table->unsignedInteger('attempts')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
            $table->foreign('climb_id')->references('id')->on('climbs')->onDelete('restrict');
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
