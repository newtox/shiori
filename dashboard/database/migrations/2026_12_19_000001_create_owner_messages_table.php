<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('owner_messages')) {
            return;
        }

        Schema::create('owner_messages', function (Blueprint $table) {
            $table->id();
            $table->string('user_id', 32)->index();
            $table->boolean('from_owner');
            $table->text('content');
            $table->text('translation')->nullable();
            $table->string('translation_locale', 8)->nullable();
            $table->boolean('delivered')->default(true);
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('owner_messages');
    }
};
