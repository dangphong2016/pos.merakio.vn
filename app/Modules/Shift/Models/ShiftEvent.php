<?php

namespace App\Modules\Shift\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShiftEvent extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'shift_id', 'user_id', 'type', 'description', 'meta', 'created_at',
    ];

    protected function casts(): array
    {
        return [
            'meta' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function getIconAttribute(): string
    {
        return match ($this->type) {
            'open' => 'bi-unlock',
            'handover' => 'bi-arrow-left-right',
            'spot' => 'bi-calculator',
            'close' => 'bi-lock',
            'reconcile' => 'bi-shield-check',
            default => 'bi-dot',
        };
    }

    public function getToneAttribute(): string
    {
        return match ($this->type) {
            'open' => 'success',
            'handover' => 'info',
            'spot' => 'warning',
            'close' => 'dark',
            'reconcile' => 'success',
            default => 'muted',
        };
    }
}
