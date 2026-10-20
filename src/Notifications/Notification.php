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
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Concerns\Configurable;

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
     * The duration sentinel of a persistent notification, v5's own encoding (`persistent()` is
     * `duration('persistent')`). One field decides how long a toast lives, so `duration()` and
     * `persistent()` cannot disagree.
     */
    public const string PERSISTENT = 'persistent';

    /**
     * Two is what the toast library supports (one action, one cancel) and what Filament's examples
     * show; a third has nowhere to render. A toast counts its downloads against it.
     */
    public const int MAX_ACTIONS = 2;

    /**
     * Stamped on every stored payload as `data->format`, as Filament stamps `'filament'`:
     * Laravel's `notifications` table holds every notification an application sends, so a reader
     * must scope on it or render a mail receipt as a toast.
     */
    public const string FORMAT = 'oriel';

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
     * The optional id follows v5's `make(?string $id = null)`. A predictable id makes a repeat
     * send update the toast already on screen rather than stack a second one.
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

    /**
     * Filament's convenience: a duration expressed in seconds.
     */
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
     * An icon name from the renderer's registry (lucide on the reference stack, where v5 uses
     * Heroicons): `registerIcons()` governs which exist, and an unknown name renders nothing with
     * a development warning.
     */
    public function icon(string $icon): self
    {
        $this->icon = $icon;

        return $this;
    }

    /**
     * Left unset, the icon takes the notification's status colour, as v5's `getBaseIconColor() ??
     * getStatus()` does.
     */
    public function iconColor(string $iconColor): self
    {
        $this->iconColor = $iconColor;

        return $this;
    }

    /**
     * Buttons on the toast. Each is a real Action node, the shape v5 embeds through
     * `$action->toArray()`, so confirmation, colour, disabled state and both click behaviours
     * arrive with no second dispatch path. A modal form is refused: the effects channel opens a
     * modal from a handler instead.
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
        $session = session();

        /** @var list<array<string, mixed>> $pending */
        $pending = $session->get(self::FLASH_KEY, []);
        $pending[] = $this->toArray();

        $session->flash(self::FLASH_KEY, $pending);

        return $this;
    }

    /**
     * Stores the notification against one or more notifiables in Laravel's own `notifications`
     * table. Oriel ships no migration for it: `php artisan make:notifications-table` is Laravel's.
     *
     * Filament's second `bool $isEventDispatched` argument fires a broadcast per recipient; Oriel
     * has no broadcast channel, so the parameter is absent rather than inert. With no per-user
     * event to fire, the whole set goes to Laravel's sender, which accepts a model, an array or a
     * collection and owns the `NotificationSending` and `NotificationSent` events.
     *
     * @param  Model|Authenticatable|Collection<array-key, mixed>|array<array-key, mixed>  $recipients
     */
    public function sendToDatabase(Model|Authenticatable|Collection|array $recipients): self
    {
        NotificationSender::send($recipients, $this->toDatabase());

        return $this;
    }

    /**
     * The Laravel notification this becomes on the database channel, matching
     * Filament's `toDatabase()`.
     */
    public function toDatabase(): DatabaseNotification
    {
        return new DatabaseNotification($this->getDatabaseMessage());
    }

    /**
     * The stored payload: the toast's wire payload with Filament's three differences
     * (`getDatabaseMessage()`). The `id` is dropped, because Laravel writes the notification's
     * uuid to the row's primary key and a second id in `data` would give two answers. The duration
     * is forced persistent, since a stored notification never auto-dismisses. `format` is stamped
     * so a reader can scope to Oriel's rows.
     *
     * Actions are refused rather than stored. Filament stores and rehydrates them for its bespoke
     * reader; Oriel's reader is a Table whose record actions are declared on the table, so stored
     * actions would be bytes nothing reads.
     *
     * @return array<string, mixed>
     */
    public function getDatabaseMessage(): array
    {
        if ($this->actions !== []) {
            throw new InvalidArgumentException('A database notification cannot carry actions: the documented reader is a Table, whose actions are declared on the table rather than read from a stored payload. Declare the action on the reader instead.');
        }

        $payload = $this->basePayload();

        if ($this->downloads !== []) {
            $payload['downloads'] = $this->downloads;
        }

        // Removed rather than overwritten in place, so the stored key order is
        // the same whether or not the author called duration().
        unset($payload['id'], $payload['duration']);

        return [...$payload, 'duration' => self::PERSISTENT, 'format' => self::FORMAT];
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
        /** @var list<array<string, mixed>> $flashed */
        $flashed = session()->get(self::FLASH_KEY, []);

        return $flashed;
    }

    /**
     * The toast's wire payload, its downloads drawn as link actions after the author's own.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $actions = [
            ...$this->actions,
            ...array_map(static fn (array $download): Action => Action::make($download['label'])->url($download['url'])->openUrlInNewTab(), $this->downloads),
        ];

        if (count($actions) > self::MAX_ACTIONS) {
            throw new InvalidArgumentException(sprintf(
                'A toast carries at most %d actions, and its downloads count as actions: %d actions and %d downloads given.',
                self::MAX_ACTIONS,
                count($this->actions),
                count($this->downloads),
            ));
        }

        $payload = $this->basePayload();

        if ($actions !== []) {
            // An action the author did not style renders as a link on a toast, as v5's
            // HasActions::getActions() stamps defaultView(LINK_VIEW).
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
