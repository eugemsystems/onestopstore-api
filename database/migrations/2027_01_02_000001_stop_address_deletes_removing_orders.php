<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Deleting an address used to delete every order that used it (ON DELETE CASCADE).
 * Now the database refuses to erase an address while an order still needs it.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->setRule('RESTRICT');
    }

    public function down(): void
    {
        $this->setRule('CASCADE');
    }

    private function setRule(string $rule): void
    {
        foreach (['billing_address_id', 'shipping_address_id'] as $column) {
            $names = DB::select(
                "SELECT k.conname FROM pg_constraint k
                 JOIN pg_attribute a ON a.attrelid = k.conrelid AND a.attnum = ANY (k.conkey)
                 WHERE k.contype = 'f' AND k.conrelid = 'orders'::regclass
                   AND k.confrelid = 'addresses'::regclass AND a.attname = ?",
                [$column]
            );
            foreach ($names as $row) {
                DB::statement('ALTER TABLE orders DROP CONSTRAINT "' . $row->conname . '"');
            }
            DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_{$column}_foreign
                FOREIGN KEY ({$column}) REFERENCES addresses (id) ON DELETE {$rule}");
        }
    }
};
