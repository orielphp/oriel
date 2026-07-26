<?php

declare(strict_types=1);

namespace Oriel\Oriel\Notifications;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification as NotificationSender;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Concerns\Configurable;

/**
 * A transient status notification raised while handling a request and shown as
 * a toast on the client (ADR-0007, extended by ADR-0035). It is not a schema
 * node: send() appends it to a flashed session channel that the package
 * auto-shares to Inertia, and the client renders each one once.
 *
 * It shares the schema components' global configuration mechanism (ADR-0013),
 * so an application can register a default status or duration once at boot.
 */
final class Notification
{
    use Configurable;

    public const string FLASH_KEY = 'oriel::notifications';

    /**
     * The duration sentinel a persistent notification carries, matching the
     * verified Filament v5 encoding (`persistent()` is `duration('persistent')`,
     * and its client checks `duration !== 'persistent'`). One field decides how
     * long a toast lives, so `duration()` and `persistent()` cannot disagree
     * (ADR-0035 N1a).
     */
    public const string PERSISTENT = 'persistent';

    /**
     * The most actions one toast may carry (ADR-0035 N3c). Two is what the
     * reference toast library structurally supports (one action, one cancel) and
     * what Filament's own examples show; a third has nowhere to render.
     */
    public const int MAX_ACTIONS = 2;

    /**
     * Stamped on every stored payload as `data->format` (ADR-0035 amendment,
     * DB1). Filament writes `'filament'` here and its reader scopes on it, which
     * is the whole reason the key exists: Laravel's `notifications` table is
     * shared by every notification an application sends, so a reader that does
     * not scope will happily render a queued mail receipt as a toast. Oriel
     * writes its own value and documents the same scoping.
     */
    public const string FORMAT = 'oriel';

    private ?string $id = null;

    private string $title = '';

    private ?string $body = null;

    private ?string $status = null;

    private int|string|null $duration = null;

    private ?string $icon = null;

    private ?string $iconColor = null;

    /** @var list<Action> */
    private array $actions = [];

    private function __construct() {}

    /**
     * The optional id follows Filament v5, whose `make(?string $id = null)` takes
     * the id as its make() argument and defaults it to a random value. A
     * predictable id makes a repeat send UPDATE the toast already on screen
     * rather than stack a second one (ADR-0035 N1b), so it is worth reaching for
     * deliberately and worth leaving alone otherwise.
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

    public function title(string $title): self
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
     * How long the toast stays, in milliseconds. Null leaves it unset, so the
     * client's own default applies and the key is omitted from the payload.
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
     * The toast stays until it is dismissed. Rides the duration field as the
     * PERSISTENT sentinel rather than a second flag, so there is one answer to
     * how long a toast lives (ADR-0035 N1a).
     */
    public function persistent(bool $condition = true): self
    {
        $this->duration = $condition ? self::PERSISTENT : null;

        return $this;
    }

    /**
     * An icon name resolved by the renderer's curated registry (ADR-0024 D3):
     * lucide names on the reference stack, so `registerIcons()` governs which
     * exist and an unknown name renders nothing with a development warning. The
     * divergence from Filament's Heroicons is the one ADR-0024 already recorded.
     */
    public function icon(string $icon): self
    {
        $this->icon = $icon;

        return $this;
    }

    /**
     * A Filament color name for the icon. Left unset the icon takes the
     * notification's status colour, matching v5's
     * `getBaseIconColor() ?? getStatus()`, so this is only for an icon that
     * should not follow its status.
     */
    public function iconColor(string $iconColor): self
    {
        $this->iconColor = $iconColor;

        return $this;
    }

    /**
     * Buttons on the toast (ADR-0035 N3a). Each one is a real Action node, the
     * same vocabulary a row or page action speaks and the same shape Filament v5
     * embeds through `$action->toArray()`, so a confirmation, a colour, a
     * disabled state, and both click behaviours (navigate with url(), post with
     * action()) all arrive with no second dispatch path.
     *
     * A modal form is refused: a toast is not a place to host one, and the
     * effects channel already opens a modal from a handler when that is what an
     * author wants.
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
     * Raises the notification: appends its payload to the flashed channel so
     * several notifications sent in one request stack in order. Flash is
     * one-shot, so it is delivered on exactly the next response.
     */
    public function send(): void
    {
        $session = session();

        /** @var list<array<string, mixed>> $pending */
        $pending = $session->get(self::FLASH_KEY, []);
        $pending[] = $this->toArray();

        $session->flash(self::FLASH_KEY, $pending);
    }

    /**
     * Stores the notification against one or more notifiables, over Laravel's
     * own `notifications` table (ADR-0035 N5). Oriel ships no migration for that
     * table: `php artisan make:notifications-table` is Laravel's, and a second
     * copy of a schema Oriel does not own would be a second source of truth.
     *
     * Filament's signature carries a second `bool $isEventDispatched` argument
     * that fires a broadcast event per recipient. Oriel has no broadcast story
     * (N5 keeps it out for an architectural reason, not a scheduling one), so
     * the parameter is absent rather than present and inert.
     *
     * Filament loops `$user->notify(...)` because it needs a per-user hook for
     * that event. With no event to fire, this hands the whole set to Laravel's
     * sender, which formats a model, an array, or a collection identically and
     * owns the `NotificationSending` / `NotificationSent` events on the way.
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
     * The stored payload: the same wire payload a toast carries, with three
     * differences, all of them Filament's (`getDatabaseMessage()` read from
     * v5.7.3).
     *
     * The `id` is dropped, because the row's own uuid becomes the id; Laravel
     * generates it on the notification object at send time and
     * `DatabaseChannel::buildPayload()` writes it to the primary key. Keeping a
     * second id inside `data` would give a reader two answers to one question.
     *
     * The duration is forced to the persistent sentinel, because a stored
     * notification has no auto-dismissal to speak of.
     *
     * And `format` is stamped, so a reader can scope to Oriel's own rows in a
     * table it shares with every other notification the application sends.
     *
     * Actions are refused rather than stored. Filament stores them whole and
     * rehydrates them, because its reader is bespoke chrome that can; Oriel's
     * reader is composed from a Table, whose record actions are declared on the
     * table rather than read per row from a payload. Storing them would write
     * bytes nothing reads, which is exactly what N3c refused when it declined to
     * port `markAsRead()` as a no-op.
     *
     * @return array<string, mixed>
     */
    public function getDatabaseMessage(): array
    {
        if ($this->actions !== []) {
            throw new InvalidArgumentException('A database notification cannot carry actions: the documented reader is a Table, whose actions are declared on the table rather than read from a stored payload. Declare the action on the reader instead.');
        }

        $payload = $this->toArray();

        // Removed rather than overwritten in place, so the stored key order is
        // the same whether or not the author called duration().
        unset($payload['id'], $payload['duration']);

        return [...$payload, 'duration' => self::PERSISTENT, 'format' => self::FORMAT];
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
     * The wire payload. id and title are always present; everything else is
     * omitted when unset, per canonical minimisation. The id is assigned once on
     * first serialization so it stays stable.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $this->id ??= bin2hex(random_bytes(16));

        $payload = [
            'id' => $this->id,
            'title' => $this->title,
        ];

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

        if ($this->actions !== []) {
            // The toast is where the default rendering is decided, exactly as
            // v5's HasActions::getActions() stamps defaultView(LINK_VIEW) on the
            // way out: an action the author did not style explicitly renders as a
            // link here, whatever it would render as on a page.
            $payload['actions'] = array_map(
                static fn (Action $action): array => $action->toNotificationNode(),
                $this->actions,
            );
        }

        return $payload;
    }

    private function status(string $status): self
    {
        $this->status = $status;

        return $this;
    }
}
