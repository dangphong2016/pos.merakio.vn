<?php

namespace App\Modules\Shift\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShiftHandover extends Model
{
    protected $fillable = [
        'shift_id', 'from_user_id', 'to_user_id', 'counted_cash', 'note', 'accepted_at',
    ];

    protected function casts(): array
    {
        return [
            'counted_cash' => 'decimal:2',
            'accepted_at' => 'datetime',
        ];
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    public function fromUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'from_user_id');
    }

    public function toUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'to_user_id');
    }
}
