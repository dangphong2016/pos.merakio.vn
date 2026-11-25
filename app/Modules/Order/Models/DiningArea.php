<?php

namespace App\Modules\Order\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DiningArea extends Model
{
    protected $table = 'dining_areas';

    protected $fillable = ['name', 'code', 'sort_order', 'status'];

    public function tables(): HasMany
    {
        return $this->hasMany(DiningTable::class, 'area_id')->orderBy('sort_order');
    }

    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }
}
