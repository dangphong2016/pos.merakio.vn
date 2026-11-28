<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bảng lưu các giá trị cấu hình do quản trị viên chỉnh trong màn hình
 * /admin/settings. Chỉ những giá trị ĐÃ ĐƯỢC GHI ĐÈ mới nằm ở đây; phần còn
 * lại lấy từ schema + mặc định trong app/Modules/Setting/Support/SettingSchema.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 100)->unique();
            $table->text('value')->nullable();
            $table->string('group_key', 50)->default('general')->index();
            $table->string('type', 20)->default('text');
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
    }
};
