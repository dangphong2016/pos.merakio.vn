<?php

namespace App\Modules\Ingredient\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Đơn vị tính dùng chung cho nguyên liệu và quy đổi kho.
 *
 * Một đơn vị thuộc một nhóm đo (weight, volume, quantity...) và cặp
 * (type, symbol) là duy nhất — ví dụ weight/g và weight/kg là hai đơn vị khác nhau.
 */
class Unit extends Model
{
    protected $table = 'units';

    public const TYPE_WEIGHT = 'weight';

    public const TYPE_VOLUME = 'volume';

    public const TYPE_QUANTITY = 'quantity';

    public const TYPE_LENGTH = 'length';

    public const TYPE_TIME = 'time';

    public const TYPE_OTHER = 'other';

    /** @var array<string, string> */
    public const TYPES = [
        self::TYPE_WEIGHT => 'Khối lượng',
        self::TYPE_VOLUME => 'Thể tích',
        self::TYPE_QUANTITY => 'Số lượng / đóng gói',
        self::TYPE_LENGTH => 'Độ dài',
        self::TYPE_TIME => 'Thời gian',
        self::TYPE_OTHER => 'Khác',
    ];

    protected $fillable = ['name', 'symbol', 'type'];

    public function ingredients(): HasMany
    {
        return $this->hasMany(Ingredient::class, 'unit_id');
    }

    public function ingredientUnits(): HasMany
    {
        return $this->hasMany(IngredientUnit::class);
    }

    public function getTypeLabelAttribute(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    /** Nhãn gọn "Kilogram (kg)". */
    public function getDisplayNameAttribute(): string
    {
        return trim($this->name.' ('.$this->symbol.')');
    }
}
