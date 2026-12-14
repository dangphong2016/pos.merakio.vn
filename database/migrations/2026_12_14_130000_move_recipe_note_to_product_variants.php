<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ghi chú công thức thuộc về TỪNG biến thể (size M/L…), không phải cấp sản phẩm.
 * Chuyển cột recipe_note từ products sang product_variants.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('product_variants', 'recipe_note')) {
            Schema::table('product_variants', function (Blueprint $table) {
                $table->text('recipe_note')->nullable()->after('image');
            });
        }

        if (Schema::hasColumn('products', 'recipe_note')) {
            Schema::table('products', function (Blueprint $table) {
                $table->dropColumn('recipe_note');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('products', 'recipe_note')) {
            Schema::table('products', function (Blueprint $table) {
                $table->text('recipe_note')->nullable()->after('description');
            });
        }

        if (Schema::hasColumn('product_variants', 'recipe_note')) {
            Schema::table('product_variants', function (Blueprint $table) {
                $table->dropColumn('recipe_note');
            });
        }
    }
};
