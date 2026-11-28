<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            if (! Schema::hasColumn('orders', 'vat_rate')) {
                // Thuế suất VAT đã áp cho đơn (0 = không áp dụng).
                $table->decimal('vat_rate', 5, 2)->default(0)->after('points_discount');

                // Tiền thuế VAT của đơn.
                $table->decimal('vat_amount', 12, 2)->default(0)->after('vat_rate');

                // 1 = giá món đã bao gồm VAT (thuế nằm trong total), 0 = cộng thêm vào total.
                $table->boolean('vat_included')->default(false)->after('vat_amount');
            }
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            if (Schema::hasColumn('orders', 'vat_rate')) {
                $table->dropColumn(['vat_rate', 'vat_amount', 'vat_included']);
            }
        });
    }
};
