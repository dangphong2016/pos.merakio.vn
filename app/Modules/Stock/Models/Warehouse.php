<?php

namespace App\Modules\Stock\Models;

use Illuminate\Database\Eloquent\Model;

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

    /** Kho mặc định cho phiếu nhập/xuất mới: kho đang hoạt động đầu tiên. */
    public static function default(): ?self
    {
        return static::query()->where('is_active', true)->orderBy('id')->first();
    }
}
