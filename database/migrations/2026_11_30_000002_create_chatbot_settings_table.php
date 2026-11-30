<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Small key/value store for the admin chatbot (active AI provider, optional model overrides). */
    public function up(): void
    {
        if (!Schema::hasTable('chatbot_settings')) {
            Schema::create('chatbot_settings', function (Blueprint $table) {
                $table->id();
                $table->string('key')->unique();
                $table->text('value')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('chatbot_settings');
    }
};
