<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hai bảng nền của sơ đồ bàn (khu vực + bàn) vốn được tạo tay trên máy chủ
 * trước khi có migration. Migration này chỉ tạo khi còn thiếu để bản cài mới
 * (và test dùng SQLite) có đủ schema mà không đụng vào dữ liệu đang chạy.
 *
 * Phải chạy TRƯỚC 2026_11_24_100001_create_orders_table (orders.dining_table_id
 * tham chiếu dining_tables).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('dining_areas')) {
            Schema::create('dining_areas', function (Blueprint $table) {
                $table->id();
                $table->string('name', 100);
                $table->string('code', 50)->unique();
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->string('status', 20)->default('active');
                $table->timestamps();

                $table->index('status');
            });
        }

        if (! Schema::hasTable('dining_tables')) {
            Schema::create('dining_tables', function (Blueprint $table) {
                $table->id();
                $table->foreignId('area_id')->constrained('dining_areas')->restrictOnDelete();
                $table->string('table_code', 30)->unique();
                $table->string('name', 100);
                $table->unsignedTinyInteger('capacity')->default(4);
                $table->string('status', 20)->default('available');
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->string('notes', 500)->nullable();
                $table->timestamps();

                $table->index(['area_id', 'sort_order']);
                $table->index('status');
            });
        }
    }

    public function down(): void
    {
        // Không xóa: các bảng này chứa dữ liệu vận hành và có thể đã tồn tại
        // trước khi migration được thêm vào dự án.
    }
};
