<?php

namespace App\Modules\Order\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class DiningTable extends Model
{
    public const STATUS_AVAILABLE = 'available';

    public const STATUS_OCCUPIED = 'occupied';

    public const STATUS_RESERVED = 'reserved';

    /** Trạng thái nhân viên được phép đặt tay (không phải occupied). */
    public const MANUAL_STATUSES = [self::STATUS_AVAILABLE, self::STATUS_RESERVED];

    protected $table = 'dining_tables';

    protected $fillable = [
        'area_id', 'table_code', 'name', 'capacity', 'status',
        'is_active', 'qr_token', 'sort_order', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'capacity' => 'integer',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $table) {
            if (blank($table->qr_token)) {
                $table->qr_token = static::newQrToken();
            }
        });
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(DiningArea::class, 'area_id');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'dining_table_id');
    }

    public function openOrder(): HasOne
    {
        return $this->hasOne(Order::class, 'dining_table_id')
            ->whereIn('status', Order::OPEN_STATUSES)
            ->latestOfMany();
    }

    /** Bàn còn dùng được: đang bật và khu vực chứa nó cũng đang bật. */
    public function scopeVisible(Builder $query): Builder
    {
        return $query->where('is_active', true)
            ->whereHas('area', fn (Builder $area) => $area->where('status', DiningArea::STATUS_ACTIVE));
    }

    public static function newQrToken(): string
    {
        return Str::random(48);
    }

    /** Làm mới token QR — mã QR đã in trước đó sẽ hết hiệu lực. */
    public function regenerateQrToken(): string
    {
        $this->forceFill(['qr_token' => static::newQrToken()])->save();

        return $this->qr_token;
    }

    public function publicMenuUrl(): string
    {
        return route('dining.menu.show', ['token' => $this->qr_token]);
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_AVAILABLE => 'Bàn trống',
            self::STATUS_OCCUPIED => 'Đang có khách',
            self::STATUS_RESERVED => 'Đặt trước',
            default => $this->status,
        };
    }

    public function getStatusToneAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_OCCUPIED => 'amber',
            self::STATUS_RESERVED => 'violet',
            default => 'green',
        };
    }
}
