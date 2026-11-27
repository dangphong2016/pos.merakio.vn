<?php

namespace App\Modules\Stock\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Supplier extends Model
{
    protected $table = 'suppliers';

    protected $fillable = [
        'code', 'name', 'contact_person', 'phone', 'email',
        'address', 'note', 'is_active',
    ];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** Phiếu nhập kho đã chọn nhà cung cấp này. */
    public function receipts(): HasMany
    {
        return $this->hasMany(StockReceipt::class);
    }

    public function __toString(): string
    {
        return (string) $this->name;
    }
}
