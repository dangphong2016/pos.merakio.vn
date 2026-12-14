<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Vị trí địa lý của IP trong Nhật ký hoạt động (MaxMind GeoLite2-City).
     *
     * Lưu kèm bản ghi để lịch sử không đổi khi cơ sở dữ liệu GeoIP cập nhật,
     * và để lọc/tìm kiếm được theo thành phố mà không phải tra cứu lại.
     */
    public function up(): void
    {
        Schema::table('activity_logs', function (Blueprint $table) {
            if (! Schema::hasColumn('activity_logs', 'geo_city')) {
                $table->string('geo_city', 120)->nullable()->after('ip_address');
                $table->string('geo_region', 120)->nullable()->after('geo_city');
                $table->string('geo_country', 120)->nullable()->after('geo_region');
                $table->string('geo_country_code', 2)->nullable()->after('geo_country');

                $table->index('geo_city');
            }
        });
    }

    public function down(): void
    {
        Schema::table('activity_logs', function (Blueprint $table) {
            if (Schema::hasColumn('activity_logs', 'geo_city')) {
                $table->dropIndex(['geo_city']);
                $table->dropColumn(['geo_city', 'geo_region', 'geo_country', 'geo_country_code']);
            }
        });
    }
};
