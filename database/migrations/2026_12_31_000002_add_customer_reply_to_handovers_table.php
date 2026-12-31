<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// What staff want the WhatsApp bot to tell the customer. reply_version lets the bot
// confirm exactly the text it sent, even if staff have rewritten it since.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('handovers', function (Blueprint $table) {
            $table->text('customer_reply')->nullable();
            $table->unsignedInteger('reply_version')->default(0);
            $table->unsignedBigInteger('reply_by_id')->nullable();
            $table->timestamp('reply_at')->nullable();
            $table->timestamp('reply_delivered_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('handovers', function (Blueprint $table) {
            $table->dropColumn(['customer_reply', 'reply_version', 'reply_by_id', 'reply_at', 'reply_delivered_at']);
        });
    }
};
