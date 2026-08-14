<?php

declare(strict_types=1);

namespace Oriel\Oriel\Effects;

use InvalidArgumentException;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Region;

/**
 * A one-shot client transition raised while handling a request (ADR-0018). Like
 * a Notification it is not a schema node: send() appends it to a flashed session
 * channel the package auto-shares to Inertia beside the notifications, and the
 * client processes each effect once by id.
 *
 * The channel began speaking only the modal vocabulary: open a modal from a built
 * action, close the top modal, or clear the whole stack. ADR-0039 added `refresh`
 * and ADR-0065 added `event` and `close-notification`, which is the point at which
 * the channel is general in fact rather than in intent.
 */
final class Effect
{
    public const string FLASH_KEY = 'oriel::effects';

    /**
     * A window event name (ADR-0065 D2). Deliberately narrow: a leading letter,
     * then letters, digits, and the three separators a DOM event name is spelled
     * with in practice (`-`, `_`, `:`), so a namespaced `shop:cart-updated` is
     * legal and a name carrying whitespace, a quote, or a dot is not.
     */
    private const string EVENT_NAME_PATTERN = '/^[A-Za-z][A-Za-z0-9_:-]*$/';

    private ?string $id = null;

    /**
     * @param  array<string, mixed>  $payload  Type-specific keys merged onto the wire object after id and type.
     */
    private function __construct(
        private readonly string $type,
        private readonly array $payload = [],
    ) {}

    /**
     * Opens the given action's modal on the client. The action carries its own
     * modal chrome, form schema, and submit route, so a chained modal is authored
     * with the same vocabulary as a clicked one.
     */
    public static function openModal(Action $action): self
    {
        return new self('open-modal', ['node' => $action->toNode()]);
    }

    /**
     * Closes a modal: the top of the stack when no id is given, or the modal
     * carrying that id when one is.
     */
    public static function closeModal(?string $id = null): self
    {
        return new self('close-modal', $id !== null ? ['target' => $id] : []);
    }

    public static function closeAllModals(): self
    {
        return new self('close-all-modals');
    }

    /**
     * Reloads one region and nothing else (ADR-0039 R5), as a partial visit
     * scoped to `regions.<name>`. It never navigates: the URL, the history
     * entry, the scroll position, and every other prop are left alone, so a
     * dirty form elsewhere on the page is not disturbed.
     *
     * Deferred twice before this (ADR-0018 D5, ADR-0021 D6) on reasoning that
     * held at the time: every effect arrived through a visit that already
     * carried fresh props, so a refresh directive was redundant. What changed is
     * not the effects channel but the substrate: an ADR-0033 cell edit does not
     * navigate at all, so nothing outside the edited cell refreshes, and a
     * region is the first thing narrow enough to refresh cheaply.
     *
     * The name is validated for SHAPE here, not against the page's region map.
     * An effect is raised from a request handler, which has no Page instance to
     * ask, so the map check is not available at this call site; the canonical
     * fix is to pass an identity rather than a literal
     * (`Effect::refresh(TasksRelationManager::getQueryStringIdentifier())`),
     * which cannot be misspelled. The client dev-warns and no-ops on a name the
     * current page does not declare, keeping the ADR-0018 unknown-effect
     * tolerance: an effect may legitimately outlive the page shape that raised it.
     */
    public static function refresh(string $region): self
    {
        Region::assertValidName($region);

        return new self('refresh', ['region' => $region]);
    }

    /**
     * Fires a DOM CustomEvent on `window` (ADR-0065 D2), so a handler can tell the
     * page's own JavaScript that something happened without Oriel having to know
     * what that something is.
     *
     * This is the member that makes the channel general rather than merely
     * modal-shaped, and it is a PORT: Livewire's `$this->dispatch()` reaches the
     * browser as `new CustomEvent(name, { bubbles, detail: params })`
     * (livewire/livewire `js/events.js`), which is the same primitive. v5 leans on
     * it hard enough that closing a notification IS a dispatch of this kind rather
     * than a notification API.
     *
     * THE TRUST STATEMENT. The name and the payload are AUTHOR-supplied and
     * server-built, which is ADR-0018's own trust class: the same class the schema
     * tree, every action url, and every other effect already sit in. Nothing here
     * executes. `detail` is data handed to listeners the HOST registered, so a
     * hostile-shaped payload reaches only code the host application wrote, and
     * what that code then does with it (writing it into innerHTML, assigning it to
     * location) is the host's own sink and the host's own responsibility. The docs
     * say this in those words.
     *
     * The NAME is validated where Livewire validates nothing, because a name is
     * not inert the way a payload is: an unvalidated one can be spelled `click` or
     * `submit` and, dispatched on window, is indistinguishable to a `.window`
     * listener from the real thing. The shape rule is the one `refresh` already
     * uses for a region, for the same reason: a value that becomes a key
     * somewhere else is checked where it is built.
     *
     * @param  array<string, mixed>  $payload
     */
    public static function event(string $name, array $payload = []): self
    {
        self::assertValidEventName($name);

        return new self('event', $payload === [] ? ['name' => $name] : ['name' => $name, 'payload' => $payload]);
    }

    /**
     * Closes a notification already on screen, by the id it was sent under
     * (ADR-0065 D3, closing the ADR-0035 N1a row).
     *
     * A RE-SHAPE rather than a port, and the distinction is the whole design. v5
     * has no notification-close API at all: `Notification` declares no close(), and
     * closing is `$this->dispatch('close-notification', id: $id)` landing on the
     * `x-on:close-notification.window` listener that `Notification::toEmbeddedHtml()`
     * writes onto each rendered notification (verified at v5.7.6). So in v5 this
     * is an application of the member above. It cannot be here, because Oriel's
     * toaster is vue-sonner and owns a store rather than a window listener, so a
     * generic event has nothing to land on; the renderer holds the dismissal.
     *
     * Only meaningful against an id the author chose, which is what the ADR-0035
     * N1b predictable id is for, and in practice only against a persistent()
     * notification, since anything else has usually dismissed itself already. v5's
     * own documented example pairs the two the same way.
     *
     * Closing an id that is not on screen is a SILENT no-op, not a warning. That
     * is v5's behaviour (`Notifications::removeNotification()` opens with
     * `if (! $this->notifications->has($id)) { return; }`) and it is the tolerance
     * of `closeModal`, this member's real sibling, rather than the dev-warn
     * `refresh` uses for an unknown region. The difference is which absence is
     * normal: a misspelled region is an author error, while a toast that expired
     * before the handler ran is the ordinary case, and warning on it would fire on
     * correct code.
     */
    public static function closeNotification(string $id): self
    {
        return new self('close-notification', ['target' => $id]);
    }

    public function id(string $id): self
    {
        $this->id = $id;

        return $this;
    }

    /**
     * Raises the effect: appends its payload to the flashed channel so several
     * effects sent in one request stack in order. Flash is one-shot, delivered
     * on exactly the next response.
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
     * The effects flashed for the current response, in send order. Empty when
     * none were sent. This is what the package shares to Inertia.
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
     * Refuses an event name that could not be dispatched deliberately, at the
     * moment it is written rather than on the client where the stack trace is
     * gone. Livewire performs no such check, so this is a place Oriel is stricter
     * than the oracle on purpose (ADR-0065 D2).
     */
    private static function assertValidEventName(string $name): void
    {
        if (preg_match(self::EVENT_NAME_PATTERN, $name) !== 1) {
            throw new InvalidArgumentException(sprintf(
                'Event name "%s" must start with a letter and use only letters, digits, "-", "_" or ":": it is dispatched on window, where a loose name can shadow a native DOM event.',
                $name,
            ));
        }
    }

    /**
     * The wire payload: id and type are always present, then the type-specific
     * keys. The id is assigned once on first serialization so it stays stable.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $this->id ??= bin2hex(random_bytes(16));

        return ['id' => $this->id, 'type' => $this->type, ...$this->payload];
    }
}
