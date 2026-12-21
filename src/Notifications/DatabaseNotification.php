<?php

declare(strict_types=1);

namespace Oriel\Oriel\Notifications;

use Illuminate\Notifications\Notification as LaravelNotification;

/**
 * The Laravel notification an Oriel notification becomes on the database channel. It carries the
 * payload `Notification::getDatabaseMessage()` built and nothing else; it exists because Laravel's
 * channels dispatch notification objects, not arrays.
 *
 * The name matches Filament's, collision with Laravel's Eloquent model of the same basename
 * included: parity comes before avoiding that collision.
 *
 * The stored row's `type` is this class's FQCN (`DatabaseChannel::buildPayload()` falls back to
 * `get_class()`), a stable value to filter on, though `data->format` is the intended scoping key.
 */
final class DatabaseNotification extends LaravelNotification
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(public readonly array $payload) {}

    /**
     * Database only. A live copy is `Notification::broadcast()`'s and the
     * `DatabaseNotificationsSent` signal's business, and mail is the application's own Laravel notification.
     *
     * @return list<string>
     */
    public function via(mixed $notifiable): array
    {
        return ['database'];
    }

    /**
     * `DatabaseChannel::getData()` prefers `toDatabase()` over `toArray()`, so this decides what
     * lands in the `data` column.
     *
     * @return array<string, mixed>
     */
    public function toDatabase(mixed $notifiable): array
    {
        return $this->payload;
    }
}
