<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('customer_id')->nullable()->after('customer_phone')
                ->constrained('customers')->nullOnDelete();

            // Giảm giá bằng điểm, tách khỏi giảm giá tay và khuyến mãi.
            $table->decimal('points_discount', 12, 2)->default(0)->after('promotion_discount');

            $table->unsignedInteger('points_redeemed')->default(0)->after('points_discount');
            $table->unsignedInteger('points_earned')->default(0)->after('points_redeemed');
            $table->timestamp('loyalty_settled_at')->nullable()->after('points_earned');

            $table->index(['customer_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['customer_id', 'status']);
            $table->dropConstrainedForeignId('customer_id');
            $table->dropColumn(['points_discount', 'points_redeemed', 'points_earned', 'loyalty_settled_at']);
        });
    }
};
