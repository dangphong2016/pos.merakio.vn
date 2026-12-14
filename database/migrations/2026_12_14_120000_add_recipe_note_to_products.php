<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ghi chú chung cho công thức pha chế của sản phẩm (áp dụng cho mọi biến thể),
 * khác với định lượng nguyên liệu riêng của từng biến thể.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('products', 'recipe_note')) {
            return;
        }

        Schema::table('products', function (Blueprint $table) {
            $table->text('recipe_note')->nullable()->after('description');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('products', 'recipe_note')) {
            return;
        }

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('recipe_note');
        });
    }
};
