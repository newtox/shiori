<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('guilds', 'left_at')) {
            Schema::table('guilds', fn (Blueprint $table) => $table->dateTime('left_at')->nullable()->index());
        }
    }

    public function down(): void
    {
        Schema::table('guilds', fn (Blueprint $table) => $table->dropColumn('left_at'));
    }
};
