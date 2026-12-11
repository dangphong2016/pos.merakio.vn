<?php

namespace App\Modules\Stock\Models;

use App\Modules\Setting\Support\Settings;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Warehouse extends Model
{
    protected $table = 'warehouses';

    protected $fillable = ['code', 'name', 'address', 'note', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function __toString(): string
    {
        return (string) $this->name;
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(StockReceipt::class);
    }

    public function issues(): HasMany
    {
        return $this->hasMany(StockIssue::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    /**
     * Kho mặc định dùng cho POS và phiếu nhập/xuất mới.
     *
     * Ưu tiên cấu hình "Kho mặc định của POS" (đặt tại Cài đặt → Kho & nguyên
     * liệu, hoặc config pos.stock.default_warehouse_id). Kho đã bị tắt/không
     * còn tồn tại sẽ được bỏ qua để hệ thống tự rơi về kho đầu tiên — bán hàng
     * không bao giờ bị chặn chỉ vì cấu hình kho lỗi thời.
     */
    public static function default(): ?self
    {
        $configuredId = config('pos.stock.default_warehouse_id');

        // applyToConfig() chạy ở boot nên config thường đã có giá trị.
        // Đọc thẳng Settings làm phương án dự phòng cho các đường gọi sớm
        // (console/test) chưa kịp apply: settings là nguồn sự thật.
        if (($configuredId === null || $configuredId === '') && class_exists(Settings::class)) {
            $configuredId = Settings::get('stock_default_warehouse_id');
        }

        if ($configuredId !== null && $configuredId !== '' && (int) $configuredId > 0) {
            $configured = static::query()
                ->where('is_active', true)
                ->whereKey((int) $configuredId)
                ->first();

            if ($configured) {
                return $configured;
            }
        }

        return static::query()->where('is_active', true)->orderBy('id')->first();
    }

    /** Kho (id) sẽ được ghi vào bút toán bán hàng/hoàn trả — chính là kho mặc định ở trên. */
    public static function defaultId(): ?int
    {
        $warehouse = static::default();

        return $warehouse?->id;
    }
}
