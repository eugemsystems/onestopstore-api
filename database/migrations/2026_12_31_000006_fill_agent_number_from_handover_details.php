<?php

use App\Models\Handover;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Handovers received before the number had its own field often name it in their details. */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('handovers')->whereNull('agent_number')->whereNotNull('details')->orderBy('id')
            ->each(function (object $row) {
                if ($number = Handover::agentNumberIn($row->details)) {
                    DB::table('handovers')->where('id', $row->id)->update(['agent_number' => $number]);
                }
            });
    }

    public function down(): void
    {
        // The numbers came from the details, which are still there.
    }
};
