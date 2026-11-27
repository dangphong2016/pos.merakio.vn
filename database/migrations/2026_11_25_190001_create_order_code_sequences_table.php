<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_code_sequences', function (Blueprint $table) {
            $table->date('day')->primary();
            $table->unsignedInteger('last_number')->default(0);
            $table->timestamps();
        });

        // Khởi tạo số cuối của hôm nay từ dữ liệu đơn đã có để không cấp trùng mã.
        $prefix = 'POS-'.now()->format('ymd').'-';
        $lastCode = DB::table('orders')
            ->where('code', 'like', $prefix.'%')
            ->orderByDesc('code')
            ->value('code');

        DB::table('order_code_sequences')->insert([
            'day' => now()->toDateString(),
            'last_number' => $lastCode ? (int) substr($lastCode, -4) : 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('order_code_sequences');
    }
};
