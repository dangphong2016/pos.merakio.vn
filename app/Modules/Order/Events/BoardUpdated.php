<?php

namespace App\Modules\Order\Events;

use App\Modules\Order\Support\BoardState;
use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Pushed to every POS screen whenever the table map or the list of open
 * takeaway orders changes. The payload is the whole board snapshot so a
 * client that missed an intermediate event never drifts.
 */
class BoardUpdated implements ShouldBroadcastNow
{
    use Dispatchable;

    public function __construct(
        public string $reason = 'update',
        public ?int $actorId = null,
    ) {
    }

    /**
     * @return array<int, Channel>
     */
    public function broadcastOn(): array
    {
        return [new Channel('pos.board')];
    }

    public function broadcastAs(): string
    {
        return 'BoardUpdated';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        $state = BoardState::make();

        return [
            'reason' => $this->reason,
            'actor_id' => $this->actorId,
            'at' => now()->toIso8601String(),
            'board' => [
                'tables' => $state['tables'],
                'takeaways' => $state['takeaways'],
                'stats' => $state['stats'],
            ],
        ];
    }
}
