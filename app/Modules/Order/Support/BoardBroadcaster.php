<?php

namespace App\Modules\Order\Support;

use App\Modules\Order\Events\BoardUpdated;

/**
 * Fire-and-forget board realtime push. A broadcast failure (Reverb down,
 * network hiccup) must never break the POS write path that triggered it.
 */
class BoardBroadcaster
{
    public static function push(string $reason = 'update'): void
    {
        $connection = (string) config('broadcasting.default');

        if (! in_array($connection, ['reverb', 'pusher', 'ably', 'redis'], true)) {
            return;
        }

        try {
            BoardUpdated::dispatch($reason, auth()->id());
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
