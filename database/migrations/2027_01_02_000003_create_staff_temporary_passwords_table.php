<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('staff_temporary_passwords')) {
            Schema::create('staff_temporary_passwords', function (Blueprint $table) {
                $table->unsignedBigInteger('user_id')->primary();
                $table->string('password_mark', 64);
                $table->timestamp('expires_at');
                $table->timestamp('created_at')->nullable();
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_temporary_passwords');
    }
};
