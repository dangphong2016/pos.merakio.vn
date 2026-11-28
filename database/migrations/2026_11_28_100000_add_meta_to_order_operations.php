<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Ảnh chụp trạng thái trước thao tác (trạng thái đơn nguồn, khuyến mãi đã
        // gỡ, bàn đã trả trống) để "Hoàn tác gộp" khôi phục được đúng như cũ.
        Schema::table('order_operations', function (Blueprint $table) {
            $table->json('meta')->nullable()->after('items');
        });
    }

    public function down(): void
    {
        Schema::table('order_operations', function (Blueprint $table) {
            $table->dropColumn('meta');
        });
    }
};
