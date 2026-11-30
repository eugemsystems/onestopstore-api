<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Maximum total discount a coupon can give on one order, in the store's base currency (USD).
     * NULL / 0 = no cap. Example: COMIC = 5% off, capped at $100.
     */
    public function up(): void
    {
        Schema::table('coupons', function (Blueprint $table) {
            if (!Schema::hasColumn('coupons', 'max_discount')) {
                $table->decimal('max_discount', 15, 2)->nullable()->after('amount');
            }
        });
    }

    public function down(): void
    {
        Schema::table('coupons', function (Blueprint $table) {
            if (Schema::hasColumn('coupons', 'max_discount')) {
                $table->dropColumn('max_discount');
            }
        });
    }
};
