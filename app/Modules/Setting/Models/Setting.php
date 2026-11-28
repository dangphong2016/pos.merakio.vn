<?php

namespace App\Modules\Setting\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Một giá trị cấu hình đã ghi đè. Đọc/ghi qua App\Modules\Setting\Support\Settings,
 * không dùng model này trực tiếp trong view.
 */
class Setting extends Model
{
    protected $fillable = [
        'key', 'value', 'group_key', 'type', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'updated_by' => 'integer',
        ];
    }
}
