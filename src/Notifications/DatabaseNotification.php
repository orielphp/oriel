<?php

declare(strict_types=1);

namespace Oriel\Oriel\Notifications;

use Illuminate\Notifications\Notification as LaravelNotification;

/**
 * The Laravel notification an Oriel notification becomes on its way to the
 * database channel (ADR-0035 N5). It carries the already-built payload and
 * nothing else: every decision about what that payload holds was made by
 * `Notification::getDatabaseMessage()`, and this class exists only because
 * Laravel's channel system dispatches notification OBJECTS, not arrays.
 *
 * The name is Filament v5's (`Filament\Notifications\DatabaseNotification`),
 * including its collision with the Eloquent model Laravel ships under the same
 * basename. Rule 1 puts parity ahead of avoiding a collision the reference
 * implementation lives with too.
 *
 * `type` on the stored row is this class's FQCN, because
 * `DatabaseChannel::buildPayload()` falls back to `get_class($notification)`
 * when a notification declares no `databaseType()`. That is a stable value an
 * application may filter on, though `data->format` is the intended scoping key.
 */
final class DatabaseNotification extends LaravelNotification
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(public readonly array $payload) {}

    /**
     * Database only. Mail and broadcast are not Oriel's to speak for: an
     * application that wants either sends its own Laravel notification.
     *
     * @return list<string>
     */
    public function via(mixed $notifiable): array
    {
        return ['database'];
    }

    /**
     * `DatabaseChannel::getData()` prefers `toDatabase()` over `toArray()`,
     * verified in the installed framework, so this is the method that decides
     * what lands in the `data` column.
     *
     * @return array<string, mixed>
     */
    public function toDatabase(mixed $notifiable): array
    {
        return $this->payload;
    }
}
