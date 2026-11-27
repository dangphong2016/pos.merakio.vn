<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ràng buộc cứng ở tầng DB: mỗi bàn chỉ được có tối đa MỘT đơn đang mở
 * (status draft/pending). Trước đây chỉ có lockForUpdate trong Controller nên
 * bất kỳ luồng nào quên lock (hoặc lock không hiệu lực) đều có thể sinh 2 đơn.
 *
 * MySQL không có partial unique index, nên dùng cột generated VIRTUAL:
 *  - đơn đang mở  -> open_table_id = dining_table_id
 *  - đơn đã đóng -> open_table_id = NULL (unique index cho phép nhiều NULL)
 *
 * VIRTUAL (không phải STORED) vì thêm cột VIRTUAL là thao tác metadata-only trên
 * MySQL 5.7, tránh rebuild bảng orders (bảng này đang bị khóa ngoại tham chiếu).
 */
return new class extends Migration
{
    public function up(): void
    {
        $duplicates = DB::table('orders')
            ->select('dining_table_id', DB::raw('COUNT(*) as total'))
            ->whereIn('status', ['draft', 'pending'])
            ->whereNotNull('dining_table_id')
            ->groupBy('dining_table_id')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('total', 'dining_table_id');

        if ($duplicates->isNotEmpty()) {
            $list = $duplicates
                ->map(fn ($total, $tableId) => "bàn #{$tableId}: {$total} đơn")
                ->implode(', ');

            throw new RuntimeException(
                'Không thể tạo unique index vì đang có bàn nhiều đơn mở ('.$list.'). '
                .'Hãy xử lý các đơn trùng trước khi chạy migration.'
            );
        }

        // SQLite (test) hỗ trợ partial unique index, không cần cột generated.
        if (DB::connection()->getDriverName() !== 'mysql') {
            DB::statement(
                "CREATE UNIQUE INDEX `orders_open_table_unique` ON `orders` (`dining_table_id`) "
                ."WHERE `status` IN ('draft','pending') AND `dining_table_id` IS NOT NULL"
            );

            return;
        }

        DB::statement(
            "ALTER TABLE `orders` "
            ."ADD COLUMN `open_table_id` BIGINT UNSIGNED "
            ."GENERATED ALWAYS AS (IF(`status` IN ('draft','pending'), `dining_table_id`, NULL)) VIRTUAL, "
            ."ADD UNIQUE KEY `orders_open_table_unique` (`open_table_id`)"
        );
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            DB::statement('DROP INDEX IF EXISTS `orders_open_table_unique`');

            return;
        }

        if (! Schema::hasColumn('orders', 'open_table_id')) {
            return;
        }

        DB::statement(
            'ALTER TABLE `orders` '
            .'DROP INDEX `orders_open_table_unique`, '
            .'DROP COLUMN `open_table_id`'
        );
    }
};
