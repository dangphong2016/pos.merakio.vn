<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_refunds', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->decimal('amount', 12, 2);
            $table->string('method', 20)->default('cash');
            $table->string('reason', 500);

            // pending -> approved | rejected
            $table->string('status', 20)->default('pending');
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('requested_at')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->timestamps();

            $table->index(['order_id', 'status']);
            $table->index(['status', 'created_at']);
            $table->index('requested_by');
            $table->index('approved_by');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->string('refund_status', 20)->nullable()->after('status');
            $table->decimal('refunded_amount', 12, 2)->default(0)->after('refund_status');
            $table->timestamp('refunded_at')->nullable()->after('checked_out_at');
            $table->foreignId('refunded_by')->nullable()->after('refunded_at')->constrained('users')->nullOnDelete();

            $table->index(['refund_status', 'refunded_at']);
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropForeign(['refunded_by']);
            $table->dropIndex(['refund_status', 'refunded_at']);
            $table->dropColumn(['refund_status', 'refunded_amount', 'refunded_at', 'refunded_by']);
        });

        Schema::dropIfExists('order_refunds');
    }
};
