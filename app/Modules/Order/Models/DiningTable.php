<?php

namespace App\Modules\Order\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class DiningTable extends Model
{
    protected $table = 'dining_tables';

    protected $fillable = ['area_id', 'table_code', 'name', 'capacity', 'status', 'sort_order', 'notes'];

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
}
