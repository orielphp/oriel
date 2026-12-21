<?php

declare(strict_types=1);

namespace Oriel\Oriel\Notifications;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Notifications\DatabaseNotification as LaravelDatabaseNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification as NotificationSender;
use InvalidArgumentException;
use Oriel\Oriel\Notifications\Events\DatabaseNotificationsSent;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Concerns\Configurable;
use Oriel\Oriel\Support\FlashChannel;

/**
 * A transient status notification raised while handling a request and shown as a toast. It is not
 * a schema node: send() appends it to a flashed session channel shared to Inertia, and the client
 * renders each one once. It shares the components' global configuration, so an application can
 * register a default status or duration at boot.
 */
final class Notification
{
    use Configurable;

    public const string FLASH_KEY = 'oriel::notifications';

    /**
     * The duration sentinel of a persistent notification, as in v5 (`persistent()` is
     * `duration('persistent')`). One field decides how long a toast lives, so `duration()` and
     * `persistent()` cannot disagree.
     */
    public const string PERSISTENT = 'persistent';

    /**
     * Two is what the toast library supports (one action, one cancel); a third has nowhere to
     * render. A toast counts its downloads against it.
     */
    public const int MAX_ACTIONS = 2;

    /**
     * Stamped on every stored payload as `data->format`: Laravel's `notifications` table holds
     * every notification an application sends, so a reader must scope on it or render a mail
     * receipt as a toast.
     */
    public const string FORMAT = 'oriel';

    /** What a stored action may carry: a url, the three panel writes, a browser event, a post to its url, and trigger chrome. */
    private const array STORED_ACTION_PROPS = ['label', 'url', 'urlInNewTab', 'close', 'markAsRead', 'markAsUnread', 'event', 'eventData', 'postToUrl', 'color', 'disabled', 'variant', 'icon', 'iconPosition', 'size', 'tooltip', 'outlined', 'badge', 'badgeColor'];

    /** @var list<string> */
    public const array STATUSES = ['success', 'warning', 'danger', 'info'];

    private ?string $id = null;

    private ?string $title = null;

    private ?string $body = null;

    private ?string $status = null;

    private int|string|null $duration = null;

    private ?string $icon = null;

    private ?string $iconColor = null;

    /** @var list<Action> */
    private array $actions = [];

    /** @var list<array{label: string, url: string}> */
    private array $downloads = [];

    private function __construct() {}

    /**
     * A predictable id makes a repeat send update the toast already on screen rather than stack a
     * second one.
     */
    public static function make(?string $id = null): self
    {
        $notification = new self;

        if ($id !== null) {
            $notification->id($id);
        }

        $notification->configure();

        return $notification;
    }

    public function id(string $id): self
    {
        $this->id = $id;

        return $this;
    }

    /** Optional, as in v5: a toast with only a body is allowed. */
    public function title(?string $title): self
    {
        $this->title = $title;

        return $this;
    }

    public function getTitle(): ?string
    {
        return $this->title;
    }

    public function body(?string $body): self
    {
        $this->body = $body;

        return $this;
    }

    /**
     * How long the toast stays, in milliseconds. Null leaves it to the client's default and omits
     * the key.
     */
    public function duration(?int $duration): self
    {
        $this->duration = $duration;

        return $this;
    }

    /** A duration expressed in seconds. */
    public function seconds(float $seconds): self
    {
        return $this->duration((int) ($seconds * 1000));
    }

    /**
     * Files the reader can download, each a label and a url. A toast draws each as a link action
     * opening in a new tab, within MAX_ACTIONS; a database notification stores them as data, for a
     * reader table to draw as links.
     *
     * @param  list<array{label: string, url: string}>  $downloads
     */
    public function downloads(array $downloads): self
    {
        foreach ($downloads as $download) {
            if ($download['url'] === '') {
                throw new InvalidArgumentException('A download needs a url.');
            }
        }

        $this->downloads = $downloads;

        return $this;
    }

    public function persistent(bool $condition = true): self
    {
        $this->duration = $condition ? self::PERSISTENT : null;

        return $this;
    }

    /**
     * An icon name from the renderer's registry: `registerIcons()` governs which exist, and an
     * unknown name renders nothing with a development warning.
     */
    public function icon(string $icon): self
    {
        $this->icon = $icon;

        return $this;
    }

    /** Left unset, the icon takes the notification's status colour, as in v5. */
    public function iconColor(string $iconColor): self
    {
        $this->iconColor = $iconColor;

        return $this;
    }

    /**
     * Buttons on the toast. Each is a real Action node, so confirmation, colour, disabled state and
     * both click behaviours arrive with no second dispatch path. A modal form is refused: the
     * effects channel opens a modal from a handler instead.
     *
     * @param  array<Action>  $actions
     */
    public function actions(array $actions): self
    {
        if (count($actions) > self::MAX_ACTIONS) {
            throw new InvalidArgumentException(sprintf(
                'A notification carries at most %d actions, %d given.',
                self::MAX_ACTIONS,
                count($actions),
            ));
        }

        foreach ($actions as $action) {
            if ($action->opensFormModal()) {
                throw new InvalidArgumentException('A notification action cannot open a modal form; raise an open-modal effect from its handler instead.');
            }
        }

        $this->actions = array_values($actions);

        return $this;
    }

    /** One of the four the toaster draws; null clears it. */
    public function status(?string $status): self
    {
        if ($status !== null && ! in_array($status, self::STATUSES, true)) {
            throw new InvalidArgumentException(sprintf('The notification status "%s" is not one the toaster draws; use one of %s.', $status, implode(', ', self::STATUSES)));
        }

        $this->status = $status;

        return $this;
    }

    public function success(): self
    {
        return $this->status('success');
    }

    public function warning(): self
    {
        return $this->status('warning');
    }

    public function danger(): self
    {
        return $this->status('danger');
    }

    public function info(): self
    {
        return $this->status('info');
    }

    /**
     * Appends the payload to the flashed channel, so several notifications sent in one request
     * stack in order and arrive on the next response.
     */
    public function send(): static
    {
        FlashChannel::append(self::FLASH_KEY, $this->toArray());

        return $this;
    }

    /**
     * Stores the notification against one or more notifiables in Laravel's own `notifications`
     * table. Oriel ships no migration for it: `php artisan make:notifications-table` is Laravel's.
     *
     * With `$isEventDispatched`, v5's argument, each recipient also gets `DatabaseNotificationsSent`
     * on their private channel, so an open shell reloads its bell at once. The set goes to Laravel's
     * sender, which accepts a model, an array or a collection and owns the `NotificationSending`
     * and `NotificationSent` events.
     *
     * @param  Model|Authenticatable|Collection<array-key, mixed>|array<array-key, mixed>  $recipients
     */
    public function sendToDatabase(Model|Authenticatable|Collection|array $recipients, bool $isEventDispatched = false): self
    {
        NotificationSender::send($recipients, $this->toDatabase());

        if ($isEventDispatched) {
            foreach (is_iterable($recipients) ? $recipients : [$recipients] as $recipient) {
                DatabaseNotificationsSent::dispatch($recipient);
            }
        }

        return $this;
    }

    /**
     * Pushes the toast to each recipient's private channel over Laravel's broadcast channel, v5's
     * `broadcast()`. Nothing is stored and nothing is flashed: it reaches an open shell whose
     * application has set up Laravel Echo, and no one else.
     *
     * @param  Model|Authenticatable|Collection<array-key, mixed>|array<array-key, mixed>  $recipients
     */
    public function broadcast(Model|Authenticatable|Collection|array $recipients): self
    {
        NotificationSender::send($recipients, $this->toBroadcast());

        return $this;
    }

    /** The Laravel notification this becomes on the broadcast channel: the toast array, stamped with the format. */
    public function toBroadcast(): BroadcastNotification
    {
        return new BroadcastNotification([...$this->toArray(), 'format' => self::FORMAT]);
    }

    /** The Laravel notification this becomes on the database channel. */
    public function toDatabase(): DatabaseNotification
    {
        return new DatabaseNotification($this->getDatabaseMessage());
    }

    /**
     * The stored payload: the toast's wire payload with v5's three differences. The `id` is
     * dropped, because Laravel writes the notification's uuid to the row's primary key and a second
     * id in `data` would give two answers. The duration is forced persistent, since a stored
     * notification never auto-dismisses. `format` is stamped so a reader can scope to Oriel's rows.
     *
     * Actions are stored as the nodes the shell's panel draws (ADR-0169 amendment): a url, v5's
     * close, markAsRead and markAsUnread, and trigger chrome. The url is resolved here, by the
     * server, and never read from a request. An action that posts, confirms or opens a modal is
     * refused, since the panel draws it on whatever page the reader is on.
     *
     * @return array<string, mixed>
     */
    public function getDatabaseMessage(): array
    {
        $payload = $this->basePayload();

        if ($this->actions !== []) {
            $payload['actions'] = array_map(self::storedActionNode(...), $this->actions);
        }

        if ($this->downloads !== []) {
            $payload['downloads'] = $this->downloads;
        }

        // Removed rather than overwritten in place, so the stored key order is
        // the same whether or not the author called duration().
        unset($payload['id'], $payload['duration']);

        return [...$payload, 'duration' => self::PERSISTENT, 'format' => self::FORMAT];
    }

    /**
     * @return array<string, mixed>
     */
    private static function storedActionNode(Action $action): array
    {
        $node = $action->toNotificationNode();
        /** @var array<string, mixed> $props */
        $props = $node['props'] ?? [];
        $foreign = array_diff(array_keys($node), ['type', 'props', 'key']) !== [] ? ['children'] : array_keys(array_diff_key($props, array_flip(self::STORED_ACTION_PROPS)));

        if ($foreign !== []) {
            throw new InvalidArgumentException(sprintf('A stored notification action navigates with url(), posts to it with postToUrl(), fires a browser event with dispatch(), or closes, marks as read or marks as unread; "%s" also carries %s, which the panel cannot run on whatever page the reader is on.', is_string($props['label'] ?? null) ? $props['label'] : 'action', implode(', ', $foreign)));
        }

        self::assertSameOriginPost($props);

        return $node;
    }

    /**
     * v5's `postToUrl()` posts a form to the url with the reader's CSRF token, so the url must be
     * this application's own, opened in the same tab, on a toast as on a stored notification.
     *
     * @param  array<string, mixed>  $props
     */
    private static function assertSameOriginPost(array $props): void
    {
        if (($props['postToUrl'] ?? false) === true && (! is_string($props['url'] ?? null) || ($props['urlInNewTab'] ?? false) === true || ! self::isSameOriginUrl($props['url'], url('/')))) {
            throw new InvalidArgumentException('A notification action that posts with postToUrl() needs a url() on this application\'s own origin, opened in the same tab: the post carries the reader\'s CSRF token.');
        }
    }

    /**
     * A path on this origin, or an http(s) url on `$origin` (`scheme://host[:port]`). A backslash
     * or a control character fails, since a browser drops or bends them (`/\\evil` is `//evil`).
     *
     * @internal
     */
    public static function isSameOriginUrl(string $url, string $origin): bool
    {
        if (preg_match('/[\\\\\x00-\x20\x7f]/', $url) === 1) {
            return false;
        }

        if (str_starts_with($url, '/')) {
            return ! str_starts_with($url, '//');
        }

        $parts = parse_url($url);
        $root = parse_url($origin);

        $scheme = is_array($parts) ? strtolower($parts['scheme'] ?? '') : '';

        return is_array($parts) && is_array($root)
            && in_array($scheme, ['http', 'https'], true)
            && $scheme === strtolower($root['scheme'] ?? '')
            && strtolower($parts['host'] ?? '') === strtolower($root['host'] ?? '')
            && ($parts['port'] ?? null) === ($root['port'] ?? null)
            && ! isset($parts['user']);
    }

    /**
     * The notifiable's stored Oriel notifications: its own `notifications()` relation, narrowed to
     * the rows Oriel wrote, so no filter, sort or selection on top can reach another recipient's.
     *
     * @return Builder<LaravelDatabaseNotification>
     */
    public static function storedFor(Model|Authenticatable $notifiable): Builder
    {
        $relation = method_exists($notifiable, 'notifications') ? $notifiable->notifications() : null;

        if (! $relation instanceof MorphMany) {
            throw new InvalidArgumentException(sprintf('%s has no notifications() relation to read stored notifications from. Use Laravel\'s Notifiable trait on it.', get_debug_type($notifiable)));
        }

        /** @var Builder<LaravelDatabaseNotification> $query */
        $query = $relation->getQuery()->where('data->format', self::FORMAT);

        return $query;
    }

    /**
     * The notifications flashed for the current response, in send order. Empty
     * when none were sent. This is what the package shares to Inertia.
     *
     * @return list<array<string, mixed>>
     */
    public static function flashed(): array
    {
        return FlashChannel::read(self::FLASH_KEY);
    }

    /**
     * @param  array{label: string, url: string}  $download
     */
    private static function downloadAction(array $download): Action
    {
        return Action::make($download['label'])->url($download['url'])->openUrlInNewTab();
    }

    /**
     * The downloads a notification draws as link actions, for the panel that reads a stored one.
     *
     * @internal
     *
     * @param  list<array{label: string, url: string}>  $downloads
     * @return list<array<string, mixed>>
     */
    public static function downloadNodes(array $downloads): array
    {
        return array_map(static fn (array $download): array => self::downloadAction($download)->toNotificationNode(), $downloads);
    }

    /**
     * The toast's wire payload, its downloads drawn as link actions after the author's own.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $actions = [...$this->actions, ...array_map(self::downloadAction(...), $this->downloads)];

        if (count($actions) > self::MAX_ACTIONS) {
            throw new InvalidArgumentException(sprintf(
                'A toast carries at most %d actions, and its downloads count as actions: %d actions and %d downloads given.',
                self::MAX_ACTIONS,
                count($this->actions),
                count($this->downloads),
            ));
        }

        $payload = $this->basePayload();

        foreach ($this->actions as $action) {
            $props = $action->toNotificationNode()['props'] ?? [];

            if (is_array($props) && array_intersect_key($props, ['markAsRead' => true, 'markAsUnread' => true]) !== []) {
                throw new InvalidArgumentException('markAsRead() and markAsUnread() belong to a notification stored with sendToDatabase(): only a stored notification has a read state.');
            }

            if (is_array($props)) {
                /** @var array<string, mixed> $props */
                self::assertSameOriginPost($props);
            }
        }

        if ($actions !== []) {
            // An action the author did not style renders as a link on a toast, as in v5.
            $payload['actions'] = array_map(static fn (Action $action): array => $action->toNotificationNode(), $actions);
        }

        return $payload;
    }

    /**
     * What a toast and a stored notification share. The id is always present and assigned once on
     * first serialization so it stays stable; everything else is omitted when unset, per canonical
     * minimisation.
     *
     * @return array<string, mixed>
     */
    private function basePayload(): array
    {
        $this->id ??= bin2hex(random_bytes(16));

        $payload = ['id' => $this->id];

        if ($this->title !== null) {
            $payload['title'] = $this->title;
        }

        if ($this->body !== null) {
            $payload['body'] = $this->body;
        }

        if ($this->status !== null) {
            $payload['status'] = $this->status;
        }

        if ($this->duration !== null) {
            $payload['duration'] = $this->duration;
        }

        if ($this->icon !== null) {
            $payload['icon'] = $this->icon;
        }

        if ($this->iconColor !== null) {
            $payload['iconColor'] = $this->iconColor;
        }

        return $payload;
    }
}
