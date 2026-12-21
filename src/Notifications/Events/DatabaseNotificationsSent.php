<?php

declare(strict_types=1);

namespace Oriel\Oriel\Notifications\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Oriel\Oriel\Notifications\Broadcasting;

/**
 * v5's `DatabaseNotificationsSent`: a signal on the recipient's private channel that new stored
 * notifications exist, so the shell reloads its bell. It carries no payload; the reader fetches
 * the rows through their own session. After commit, so a queued broadcast cannot reach the
 * reader before the row a surrounding transaction has not yet written.
 */
final class DatabaseNotificationsSent implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    public function __construct(private readonly Model|Authenticatable $user) {}

    #[\Override]
    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel(Broadcasting::channelFor($this->user));
    }

    public function broadcastAs(): string
    {
        return 'database-notifications.sent';
    }

    /**
     * @return array<string, never>
     */
    public function broadcastWith(): array
    {
        return [];
    }
}
