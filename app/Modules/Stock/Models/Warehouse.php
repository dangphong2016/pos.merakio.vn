<?php

namespace App\Modules\Stock\Models;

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

    /** Kho mặc định cho phiếu nhập/xuất mới: kho đang hoạt động đầu tiên. */
    public static function default(): ?self
    {
        return static::query()->where('is_active', true)->orderBy('id')->first();
    }
}
