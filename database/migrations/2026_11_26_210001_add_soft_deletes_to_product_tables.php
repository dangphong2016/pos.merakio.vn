<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lưu trữ mềm sản phẩm & biến thể.
 *
 * Lý do: order_items, stocks, stock_logs… đang tham chiếu product_variants.
 * Xóa cứng làm mất dấu vết biến thể trong lịch sử đơn hàng/tồn kho. Thêm
 * deleted_at để "xóa" chỉ là ẩn khỏi menu, dữ liệu gốc vẫn còn nguyên.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->softDeletes();
        });

        Schema::table('product_variants', function (Blueprint $table) {
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::table('product_variants', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
    }
};
