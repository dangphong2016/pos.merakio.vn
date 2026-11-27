<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * QR gọi món tại bàn:
 *  - dining_tables.qr_token  : mã bí mật in trong QR, tạo lại được khi cần thu hồi mã cũ.
 *  - dining_tables.is_active : tạm ẩn bàn khỏi sơ đồ POS và menu QR.
 *  - orders.source           : phân biệt đơn nhân viên tạo (pos) và đơn khách tự gọi (qr).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dining_tables', function (Blueprint $table) {
            if (! Schema::hasColumn('dining_tables', 'is_active')) {
                $table->boolean('is_active')->default(true)->after('status');
            }

            if (! Schema::hasColumn('dining_tables', 'qr_token')) {
                $table->string('qr_token', 64)->nullable()->after('is_active');
            }
        });

        Schema::table('dining_tables', function (Blueprint $table) {
            $table->unique('qr_token', 'dining_tables_qr_token_unique');
        });

        // Cấp token cho các bàn đã có sẵn để QR hoạt động ngay sau khi migrate.
        DB::table('dining_tables')
            ->whereNull('qr_token')
            ->orderBy('id')
            ->select('id')
            ->chunk(200, function ($rows) {
                foreach ($rows as $row) {
                    DB::table('dining_tables')
                        ->where('id', $row->id)
                        ->whereNull('qr_token')
                        ->update(['qr_token' => Str::random(48)]);
                }
            });

        Schema::table('orders', function (Blueprint $table) {
            if (! Schema::hasColumn('orders', 'source')) {
                $table->string('source', 20)->default('pos')->after('type');
                $table->index('source');
            }
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            if (Schema::hasColumn('orders', 'source')) {
                $table->dropIndex(['source']);
                $table->dropColumn('source');
            }
        });

        Schema::table('dining_tables', function (Blueprint $table) {
            $table->dropUnique('dining_tables_qr_token_unique');

            if (Schema::hasColumn('dining_tables', 'qr_token')) {
                $table->dropColumn('qr_token');
            }

            if (Schema::hasColumn('dining_tables', 'is_active')) {
                $table->dropColumn('is_active');
            }
        });
    }
};
