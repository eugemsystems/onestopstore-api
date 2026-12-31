<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

// Conversations the WhatsApp bot hands over to a person. Admins always see them;
// give other roles handover.index / handover.edit on the Roles page.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('handovers', function (Blueprint $table) {
            $table->id();
            $table->string('category', 30);
            $table->string('status', 20)->default('open');
            $table->boolean('is_urgent')->default(false);
            $table->string('phone', 40);
            $table->string('customer_name')->nullable();
            $table->string('summary', 500);
            $table->text('details')->nullable();
            $table->text('conversation')->nullable();
            $table->unsignedBigInteger('order_number')->nullable();
            $table->json('extra')->nullable();
            $table->unsignedBigInteger('created_by_id')->nullable();
            $table->unsignedBigInteger('attended_by_id')->nullable();
            $table->timestamp('attended_at')->nullable();
            $table->text('attended_note')->nullable();
            $table->timestamps();

            $table->index(['status', 'category', 'created_at']);
            $table->index('phone');
        });

        foreach (['handover.index', 'handover.edit'] as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('handovers');
        Permission::whereIn('name', ['handover.index', 'handover.edit'])->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
