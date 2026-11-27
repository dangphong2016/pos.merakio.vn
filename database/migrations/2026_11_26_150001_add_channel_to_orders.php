<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Kênh bán của đơn hàng (channel):
 *  - offline: khách ngồi tại bàn hoặc ghé mua take away.
 *  - online : đơn đến từ các ứng dụng giao đồ ăn (GrabFood, ShopeeFood, beFood...).
 *
 * channel_type được lưu sẵn để báo cáo nhóm online/offline chỉ cần một cột,
 * không phải suy luận lại từ danh sách channel mỗi lần query.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            if (! Schema::hasColumn('orders', 'channel')) {
                $table->string('channel', 20)->default('dine_in')->after('source');
                $table->index('channel');
            }

            if (! Schema::hasColumn('orders', 'channel_type')) {
                $table->string('channel_type', 10)->default('offline')->after('channel');
                $table->index('channel_type');
            }
        });

        // Đơn cũ: đơn mang về = khách ghé mua, còn lại là tại bàn. Tất cả đều offline.
        DB::table('orders')->where('type', 'takeaway')->update([
            'channel' => 'takeaway',
            'channel_type' => 'offline',
        ]);

        DB::table('orders')->where('type', '!=', 'takeaway')->update([
            'channel' => 'dine_in',
            'channel_type' => 'offline',
        ]);
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            if (Schema::hasColumn('orders', 'channel_type')) {
                $table->dropIndex(['channel_type']);
                $table->dropColumn('channel_type');
            }

            if (Schema::hasColumn('orders', 'channel')) {
                $table->dropIndex(['channel']);
                $table->dropColumn('channel');
            }
        });
    }
};
