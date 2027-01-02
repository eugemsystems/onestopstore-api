<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('user_two_factor')) {
            Schema::create('user_two_factor', function (Blueprint $table) {
                $table->unsignedBigInteger('user_id')->primary();
                $table->text('secret');
                $table->text('recovery_codes');
                $table->unsignedBigInteger('last_step')->default(0);
                $table->timestamps();
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            });
        }

        // Staff and sellers sign in again, this time with a code. Connections between our own
        // systems (CRM, Cashbook) use tokens with other names and keep working.
        $customers = DB::table('model_has_roles')->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('roles.name', '!=', 'consumer')->select('model_has_roles.model_id');
        DB::table('personal_access_tokens')->whereIn('name', ['auth_token', 'admin_auth'])
            ->whereIn('tokenable_id', $customers)->delete();
    }

    public function down(): void
    {
        Schema::dropIfExists('user_two_factor');
    }
};
