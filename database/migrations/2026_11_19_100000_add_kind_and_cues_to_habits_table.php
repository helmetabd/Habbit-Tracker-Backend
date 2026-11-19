<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('habits', function (Blueprint $table) {
            // "build" = do it; "break" = avoid it (a completion row means a slip that day).
            $table->string('kind', 10)->default('build')->after('name');
            // Trigger for the habit, and what to do instead (replace, don't just delete).
            $table->string('cue')->nullable()->after('kind');
            $table->string('replacement')->nullable()->after('cue');
        });
    }

    public function down(): void
    {
        Schema::table('habits', function (Blueprint $table) {
            $table->dropColumn(['kind', 'cue', 'replacement']);
        });
    }
};
