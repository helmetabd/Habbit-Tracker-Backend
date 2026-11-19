<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('habits', function (Blueprint $table) {
            // Identity-based habits: "I am a ___" (Atomic Habits, ch. 2)
            $table->string('identity')->nullable()->after('name');

            // Habit stacking: "After I [stack_after], I will [this habit]"
            $table->foreignId('stack_after_habit_id')
                ->nullable()
                ->after('identity')
                ->constrained('habits')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('habits', function (Blueprint $table) {
            $table->dropConstrainedForeignId('stack_after_habit_id');
            $table->dropColumn('identity');
        });
    }
};
