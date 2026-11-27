<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hoàn thiện hạ tầng kho: phiếu nhập/xuất có dòng chi tiết, nhật ký biến động
 * và tồn kho cho sản phẩm bán trực tiếp (type = direct).
 *
 * Các bảng danh mục (warehouses, suppliers, stock_receipts, stock_issues) đã
 * được tạo trước đó bằng SQL tay nên migration này chỉ tạo khi còn thiếu, nhờ
 * vậy chạy được trên cả database hiện tại lẫn cài đặt mới.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('warehouses')) {
            Schema::create('warehouses', function (Blueprint $table) {
                $table->id();
                $table->string('code', 50)->unique();
                $table->string('name', 150);
                $table->string('address', 255)->nullable();
                $table->string('note', 255)->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('suppliers')) {
            Schema::create('suppliers', function (Blueprint $table) {
                $table->id();
                $table->string('code', 50)->unique();
                $table->string('name', 150);
                $table->string('contact_person', 150)->nullable();
                $table->string('phone', 30)->nullable();
                $table->string('email', 150)->nullable();
                $table->string('address', 255)->nullable();
                $table->string('note', 255)->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('stock_receipts')) {
            Schema::create('stock_receipts', function (Blueprint $table) {
                $table->id();
                $table->string('code', 50)->unique();
                $table->foreignId('warehouse_id')->constrained('warehouses');
                $table->foreignId('supplier_id')->nullable()->constrained('suppliers')->nullOnDelete();
                $table->string('supplier', 150)->nullable();
                $table->date('receipt_date');
                $table->string('note', 255)->nullable();
                $table->decimal('total_quantity', 14, 2)->default(0);
                $table->decimal('total_amount', 14, 2)->default(0);
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('stock_issues')) {
            Schema::create('stock_issues', function (Blueprint $table) {
                $table->id();
                $table->string('code', 50)->unique();
                $table->foreignId('warehouse_id')->constrained('warehouses');
                $table->string('reason', 150)->nullable();
                $table->date('issue_date');
                $table->string('note', 255)->nullable();
                $table->decimal('total_quantity', 14, 2)->default(0);
                $table->decimal('total_amount', 14, 2)->default(0);
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (! Schema::hasColumn('stock_issues', 'total_amount')) {
            Schema::table('stock_issues', function (Blueprint $table) {
                $table->decimal('total_amount', 14, 2)->default(0)->after('total_quantity');
            });
        }

        if (! Schema::hasTable('stock_receipt_items')) {
            Schema::create('stock_receipt_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('stock_receipt_id')->constrained('stock_receipts')->cascadeOnDelete();
                $table->string('item_type', 20); // ingredient | product
                $table->unsignedBigInteger('ingredient_id')->nullable();
                $table->unsignedBigInteger('product_id')->nullable();
                $table->unsignedBigInteger('unit_id')->nullable();
                $table->string('unit_name', 50)->nullable();
                $table->decimal('quantity', 14, 4)->default(0);       // theo đơn vị nhập
                $table->decimal('conversion_factor', 15, 4)->default(1); // về đơn vị cơ sở
                $table->decimal('base_quantity', 14, 4)->default(0); // đơn vị cơ sở / đơn vị sản phẩm
                $table->decimal('unit_cost', 14, 2)->default(0);     // giá trên 1 đơn vị nhập
                $table->decimal('line_total', 14, 2)->default(0);
                $table->string('note', 255)->nullable();
                $table->timestamps();

                $table->index(['item_type', 'ingredient_id']);
                $table->index(['item_type', 'product_id']);
            });
        }

        if (! Schema::hasTable('stock_issue_items')) {
            Schema::create('stock_issue_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('stock_issue_id')->constrained('stock_issues')->cascadeOnDelete();
                $table->string('item_type', 20);
                $table->unsignedBigInteger('ingredient_id')->nullable();
                $table->unsignedBigInteger('product_id')->nullable();
                $table->unsignedBigInteger('unit_id')->nullable();
                $table->string('unit_name', 50)->nullable();
                $table->decimal('quantity', 14, 4)->default(0);
                $table->decimal('conversion_factor', 15, 4)->default(1);
                $table->decimal('base_quantity', 14, 4)->default(0);
                $table->decimal('unit_cost', 14, 2)->default(0);
                $table->decimal('line_total', 14, 2)->default(0);
                $table->string('note', 255)->nullable();
                $table->timestamps();

                $table->index(['item_type', 'ingredient_id']);
                $table->index(['item_type', 'product_id']);
            });
        }

        if (! Schema::hasTable('stock_movements')) {
            Schema::create('stock_movements', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('warehouse_id')->nullable();
                $table->string('item_type', 20); // ingredient | product
                $table->unsignedBigInteger('ingredient_id')->nullable();
                $table->unsignedBigInteger('product_id')->nullable();
                $table->string('direction', 3); // in | out
                $table->string('source', 30);   // purchase | issue | sale | refund | adjust | opening
                $table->string('source_type', 50)->nullable();
                $table->unsignedBigInteger('source_id')->nullable();
                $table->string('source_code', 50)->nullable();
                $table->decimal('quantity', 16, 4)->default(0); // base unit / product unit
                $table->unsignedBigInteger('unit_id')->nullable();
                $table->decimal('unit_cost', 14, 2)->default(0);
                $table->decimal('amount', 14, 2)->default(0);
                $table->decimal('balance_after', 16, 4)->default(0);
                $table->string('note', 255)->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['item_type', 'ingredient_id', 'created_at'], 'stock_movements_ingredient_idx');
                $table->index(['item_type', 'product_id', 'created_at'], 'stock_movements_product_idx');
                $table->index(['source', 'source_id']);
                $table->index(['direction', 'created_at']);
            });
        }

        if (Schema::hasTable('ingredients') && ! Schema::hasColumn('ingredients', 'low_stock_threshold')) {
            Schema::table('ingredients', function (Blueprint $table) {
                $table->decimal('low_stock_threshold', 14, 2)->default(0)->after('stock_quantity');
            });
        }

        if (Schema::hasTable('products') && ! Schema::hasColumn('products', 'stock_quantity')) {
            Schema::table('products', function (Blueprint $table) {
                $table->decimal('stock_quantity', 14, 2)->default(0)->after('is_active');
            });
        }

        if (Schema::hasTable('products') && ! Schema::hasColumn('products', 'low_stock_threshold')) {
            Schema::table('products', function (Blueprint $table) {
                $table->decimal('low_stock_threshold', 14, 2)->default(0)->after('stock_quantity');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('stock_issue_items');
        Schema::dropIfExists('stock_receipt_items');

        if (Schema::hasColumn('products', 'low_stock_threshold')) {
            Schema::table('products', function (Blueprint $table) {
                $table->dropColumn('low_stock_threshold');
            });
        }

        if (Schema::hasColumn('products', 'stock_quantity')) {
            Schema::table('products', function (Blueprint $table) {
                $table->dropColumn('stock_quantity');
            });
        }

        if (Schema::hasColumn('ingredients', 'low_stock_threshold')) {
            Schema::table('ingredients', function (Blueprint $table) {
                $table->dropColumn('low_stock_threshold');
            });
        }

        if (Schema::hasColumn('stock_issues', 'total_amount')) {
            Schema::table('stock_issues', function (Blueprint $table) {
                $table->dropColumn('total_amount');
            });
        }
    }
};
