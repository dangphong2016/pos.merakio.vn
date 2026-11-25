<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shifts', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('opened_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 16)->default('open')->index();
            $table->timestamp('opened_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->decimal('opening_cash', 15, 0)->default(0);
            $table->decimal('expected_cash', 15, 0)->nullable();
            $table->decimal('counted_cash', 15, 0)->nullable();
            $table->decimal('difference', 15, 0)->nullable();
            $table->decimal('cash_revenue', 15, 0)->default(0);
            $table->decimal('transfer_revenue', 15, 0)->default(0);
            $table->decimal('total_revenue', 15, 0)->default(0);
            $table->decimal('discount_total', 15, 0)->default(0);
            $table->unsignedInteger('order_count')->default(0);
            $table->unsignedInteger('cancelled_count')->default(0);
            $table->text('opening_note')->nullable();
            $table->text('close_note')->nullable();
            $table->timestamp('reconciled_at')->nullable();
            $table->foreignId('reconciled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reconcile_status', 16)->nullable();
            $table->text('reconcile_note')->nullable();
            $table->timestamps();
        });

        Schema::create('shift_cash_counts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shift_id')->constrained('shifts')->cascadeOnDelete();
            $table->string('phase', 16); // opening | closing | handover | spot
            $table->unsignedInteger('denomination');
            $table->unsignedInteger('quantity')->default(0);
            $table->decimal('amount', 15, 0)->default(0);
            $table->foreignId('counted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['shift_id', 'phase']);
        });

        Schema::create('shift_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shift_id')->constrained('shifts')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type', 32);
            $table->string('description', 500);
            $table->json('meta')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['shift_id', 'id']);
        });

        Schema::create('shift_handovers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shift_id')->constrained('shifts')->cascadeOnDelete();
            $table->foreignId('from_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('to_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->decimal('counted_cash', 15, 0)->default(0);
            $table->text('note')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamps();
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('shift_id')->nullable()->after('created_by')->constrained('shifts')->nullOnDelete();
            $table->index('shift_id');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('shift_id');
        });

        Schema::dropIfExists('shift_handovers');
        Schema::dropIfExists('shift_events');
        Schema::dropIfExists('shift_cash_counts');
        Schema::dropIfExists('shifts');
    }
};
