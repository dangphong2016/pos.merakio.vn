<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bảng khuyến mãi được tạo trực tiếp trên môi trường dev trước đó.
 * Migration này bảo đảm cài đặt mới vẫn có đủ bảng, còn database hiện tại
 * (đã có bảng) sẽ được bỏ qua để không mất dữ liệu.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('promotions')) {
            Schema::create('promotions', function (Blueprint $table) {
                $table->id();
                $table->string('code', 50)->unique();
                $table->string('name', 150);
                $table->string('type', 30)->default('voucher_percent');
                $table->text('description')->nullable();
                $table->string('applies_to', 20)->default('all');
                $table->decimal('discount_percent', 5, 2)->nullable();
                $table->decimal('max_discount_amount', 12, 0)->nullable();
                $table->decimal('min_order_amount', 12, 0)->default(0);
                $table->decimal('combo_price', 12, 0)->nullable();
                $table->string('happy_start_time', 5)->nullable();
                $table->string('happy_end_time', 5)->nullable();
                $table->string('weekdays', 30)->nullable();
                $table->date('starts_at')->nullable();
                $table->date('ends_at')->nullable();
                $table->unsignedInteger('usage_limit')->nullable();
                $table->unsignedInteger('used_count')->default(0);
                $table->unsignedSmallInteger('per_customer_limit')->nullable();
                $table->unsignedSmallInteger('priority')->default(0);
                $table->string('status', 20)->default('draft');
                $table->string('notes', 1000)->nullable();
                $table->timestamps();

                $table->index(['starts_at', 'ends_at']);
                $table->index('status');
                $table->index('type');
                $table->index(['type', 'status']);
            });
        }

        if (! Schema::hasTable('promotion_items')) {
            Schema::create('promotion_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('promotion_id')->constrained('promotions')->cascadeOnDelete();
                $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
                $table->unsignedSmallInteger('quantity')->default(1);
                $table->timestamps();

                $table->unique(['promotion_id', 'product_id'], 'promotion_product_unique');
            });
        }
    }

    public function down(): void
    {
        // Không xoá: hai bảng này có thể đã tồn tại trước migration.
    }
};
