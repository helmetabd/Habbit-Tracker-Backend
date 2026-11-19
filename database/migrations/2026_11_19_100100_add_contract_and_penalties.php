<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('habits', function (Blueprint $table) {
            // Habit contract: what you owe if you miss, and who sees it.
            $table->string('consequence')->nullable()->after('replacement');
            $table->string('witness')->nullable()->after('consequence');
        });

        // A row means the penalty for that day is paid. Owed penalties are derived, not stored.
        Schema::create('habit_penalties', function (Blueprint $table) {
            $table->id();
            $table->foreignId('habit_id')->constrained()->cascadeOnDelete();
            $table->date('missed_on');
            $table->timestamps();

            $table->unique(['habit_id', 'missed_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('habit_penalties');
        Schema::table('habits', function (Blueprint $table) {
            $table->dropColumn(['consequence', 'witness']);
        });
    }
};
