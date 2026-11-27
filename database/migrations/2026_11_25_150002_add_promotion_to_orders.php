<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            if (! Schema::hasColumn('orders', 'promotion_id')) {
                $table->foreignId('promotion_id')->nullable()->after('discount_amount')
                    ->constrained('promotions')->nullOnDelete();
                $table->string('promotion_code', 50)->nullable()->after('promotion_id');
                $table->string('promotion_name', 150)->nullable()->after('promotion_code');
                $table->decimal('promotion_discount', 12, 0)->default(0)->after('promotion_name');
            }
        });

        if (! Schema::hasTable('promotion_usages')) {
            Schema::create('promotion_usages', function (Blueprint $table) {
                $table->id();
                $table->foreignId('promotion_id')->constrained('promotions')->cascadeOnDelete();
                $table->foreignId('order_id')->unique()->constrained('orders')->cascadeOnDelete();
                $table->string('customer_phone', 30)->nullable();
                $table->decimal('discount_amount', 12, 0)->default(0);
                $table->timestamps();

                $table->index(['promotion_id', 'customer_phone']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('promotion_usages');

        Schema::table('orders', function (Blueprint $table) {
            if (Schema::hasColumn('orders', 'promotion_id')) {
                $table->dropConstrainedForeignId('promotion_id');
                $table->dropColumn(['promotion_code', 'promotion_name', 'promotion_discount']);
            }
        });
    }
};
