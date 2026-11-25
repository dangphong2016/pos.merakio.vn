<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->string('status', 20)->default('queued')->after('modifiers_key');
            $table->timestamp('sent_to_kitchen_at')->nullable()->after('status');
            $table->timestamp('started_at')->nullable()->after('sent_to_kitchen_at');
            $table->timestamp('ready_at')->nullable()->after('started_at');
            $table->timestamp('served_at')->nullable()->after('ready_at');

            $table->index('status');
            $table->index('sent_to_kitchen_at');
        });
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropIndex(['status']);
            $table->dropIndex(['sent_to_kitchen_at']);
            $table->dropColumn(['status', 'sent_to_kitchen_at', 'started_at', 'ready_at', 'served_at']);
        });
    }
};
