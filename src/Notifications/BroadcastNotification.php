<?php

declare(strict_types=1);

namespace Oriel\Oriel\Notifications;

use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Notification as LaravelNotification;

/**
 * The Laravel notification an Oriel toast becomes on the broadcast channel, v5's `BroadcastNotification`.
 * It carries the toast array `Notification::toArray()` built and the `oriel` format stamp, nothing
 * the reader's session could not already fetch.
 */
final class BroadcastNotification extends LaravelNotification
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(public readonly array $payload) {}

    /**
     * Broadcast only, as `DatabaseNotification` is database only.
     *
     * @return list<string>
     */
    public function via(mixed $notifiable): array
    {
        return ['broadcast'];
    }

    public function toBroadcast(mixed $notifiable): BroadcastMessage
    {
        return new BroadcastMessage($this->payload);
    }

    /**
     * Laravel's default merges its own notification uuid over the payload's `id`, which would drop
     * the id the author gave `Notification::make('greeting')` and defeat the toast's update in
     * place. Laravel asks the notification first, so the author's id stays.
     *
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [...$this->payload, 'type' => self::class];
    }
}
