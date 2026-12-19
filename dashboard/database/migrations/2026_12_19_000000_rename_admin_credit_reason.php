<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('credit_transactions')) {
            DB::table('credit_transactions')->where('reason', 'admin')->update(['reason' => 'owner']);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('credit_transactions')) {
            DB::table('credit_transactions')->where('reason', 'owner')->update(['reason' => 'admin']);
        }
    }
};
