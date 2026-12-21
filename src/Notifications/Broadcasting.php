<?php

declare(strict_types=1);

namespace Oriel\Oriel\Notifications;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * The server half of live notifications. Oriel opens no socket and registers no channel: the
 * application owns Echo, the broadcaster and `routes/channels.php`. This tells the shell which
 * private channel the signed in reader listens on, by the rule Laravel and v5 both use.
 */
final class Broadcasting
{
    /** The shared prop the shell reads. */
    public const string PROP = 'orielBroadcast';

    /** Broadcast drivers that deliver nothing to a browser. */
    private const array INERT_DRIVERS = ['null', 'log'];

    /**
     * Merged into the host's shared props: nothing at all while no broadcaster is configured, so an
     * application without one sends no extra bytes. With one, null for a guest.
     *
     * @return array<string, Closure(): ?array{channel: string}>
     */
    public static function share(): array
    {
        $driver = config('broadcasting.default');

        if (! is_string($driver) || $driver === '' || in_array($driver, self::INERT_DRIVERS, true)) {
            return [];
        }

        return [self::PROP => static function (): ?array {
            $user = auth()->user();

            return $user instanceof Model ? ['channel' => self::channelFor($user)] : null;
        }];
    }

    /**
     * Laravel's rule for a notifiable's private channel: `receivesBroadcastNotificationsOn()` when
     * the model defines it, else its class name with dots and its key. It is asked with an Oriel
     * notification, as Laravel asks it with the one being broadcast, so a model that branches on
     * the notification type answers the same here.
     */
    public static function channelFor(Model|Authenticatable $notifiable): string
    {
        if (method_exists($notifiable, 'receivesBroadcastNotificationsOn')) {
            $channel = $notifiable->receivesBroadcastNotificationsOn(new BroadcastNotification([]));

            return is_string($channel) ? $channel : throw new InvalidArgumentException(sprintf(
                '%s::receivesBroadcastNotificationsOn() returned %s. Oriel\'s shell listens on one private channel, so it must return a channel name.',
                $notifiable::class,
                get_debug_type($channel),
            ));
        }

        $key = $notifiable instanceof Model ? $notifiable->getKey() : $notifiable->getAuthIdentifier();

        return str_replace('\\', '.', $notifiable::class).'.'.(is_scalar($key) ? $key : '');
    }
}
