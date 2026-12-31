<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('handovers', function (Blueprint $table) {
            $table->string('agent_name', 100)->nullable()->after('phone');
            $table->index('created_by_id');
        });
    }

    public function down(): void
    {
        Schema::table('handovers', function (Blueprint $table) {
            $table->dropIndex(['created_by_id']);
            $table->dropColumn('agent_name');
        });
    }
};
