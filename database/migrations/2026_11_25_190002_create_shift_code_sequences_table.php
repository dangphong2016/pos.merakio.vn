<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shift_code_sequences', function (Blueprint $table) {
            $table->date('day')->primary();
            $table->unsignedInteger('last_number')->default(0);
            $table->timestamps();
        });

        // Khởi tạo số cuối của hôm nay từ dữ liệu ca đã có để không cấp trùng mã.
        $prefix = 'CA-'.now()->format('ymd').'-';
        $lastCode = DB::table('shifts')
            ->where('code', 'like', $prefix.'%')
            ->orderByDesc('code')
            ->value('code');

        $seed = 0;
        if ($lastCode) {
            $tail = strrchr($lastCode, '-');
            $seed = $tail === false ? 0 : (int) substr($tail, 1);
        }

        DB::table('shift_code_sequences')->insert([
            'day' => now()->toDateString(),
            'last_number' => $seed,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('shift_code_sequences');
    }
};
