<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();

            // Who did it (snapshot kept even if the account is renamed/deleted).
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('user_name', 150)->nullable();
            $table->string('user_role', 20)->nullable();

            // What happened.
            $table->string('action', 60);
            $table->string('category', 30)->default('system');
            $table->string('description', 500);

            // Generic subject (order, order item, ...).
            $table->string('subject_type', 60)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();

            // Business context snapshots for fast filtering.
            $table->foreignId('order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->string('order_code', 30)->nullable();
            $table->foreignId('table_id')->nullable()->constrained('dining_tables')->nullOnDelete();
            $table->string('table_name', 60)->nullable();
            $table->decimal('amount', 14, 2)->nullable();

            $table->json('meta')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();

            // Append-only: created_at only, no updated_at.
            $table->timestamp('created_at')->useCurrent();

            $table->index('created_at');
            $table->index(['user_id', 'created_at']);
            $table->index(['category', 'created_at']);
            $table->index(['action', 'created_at']);
            $table->index('order_id');
            $table->index('order_code');
            $table->index('table_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_logs');
    }
};
