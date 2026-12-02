<?php

declare(strict_types=1);

namespace Oriel\Oriel\Effects;

use InvalidArgumentException;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Region;

/**
 * A one-shot client transition raised while handling a request. Like a Notification it is not a
 * schema node: send() appends it to a flashed session channel shared to Inertia beside the
 * notifications, and the client processes each effect once by id.
 */
final class Effect
{
    public const string FLASH_KEY = 'oriel::effects';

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
     * The action carries its own modal chrome, form and submit route, so a chained modal is
     * authored like a clicked one.
     */
    public static function openModal(Action $action): self
    {
        return new self('open-modal', ['node' => $action->toNode()]);
    }

    /** Closes the top modal, or the modal carrying the given id. */
    public static function closeModal(?string $id = null): self
    {
        return new self('close-modal', $id !== null ? ['target' => $id] : []);
    }

    public static function closeAllModals(): self
    {
        return new self('close-all-modals');
    }

    /**
     * Reloads one region and nothing else, as a partial visit scoped to `regions.<name>`. It never
     * navigates, so the URL, history, scroll position and a dirty form elsewhere are left alone.
     *
     * The name is checked for shape only: a request handler has no Page to check the region map
     * against. Pass an identity rather than a literal
     * (`Effect::refresh(TasksRelationManager::getQueryStringIdentifier())`) so it cannot be
     * misspelled. The client dev-warns and no-ops on a name the current page does not declare,
     * since an effect may outlive the page shape that raised it.
     */
    public static function refresh(string $region): self
    {
        Region::assertValidName($region);

        return new self('refresh', ['region' => $region]);
    }

    /**
     * Fires a DOM CustomEvent on `window`.
     *
     * The name and payload are author-supplied and server-built, the same trust class as the
     * schema tree. Nothing here executes: `detail` reaches only listeners the host registered, and
     * what they do with it is the host's responsibility.
     *
     * The name is validated because an unvalidated name could be `click` or `submit`, which a
     * `.window` listener cannot tell from the real event.
     *
     * @param  array<string, mixed>  $payload
     */
    public static function event(string $name, array $payload = []): self
    {
        self::assertValidEventName($name);

        return new self('event', $payload === [] ? ['name' => $name] : ['name' => $name, 'payload' => $payload]);
    }

    /**
     * Closes a notification already on screen, by the id it was sent under. The renderer's toast
     * store holds the dismissal. Useful against an author-chosen id, in practice on a persistent()
     * notification.
     *
     * An id not on screen is a silent no-op, as in v5: a toast that expired before the handler ran
     * is the ordinary case, unlike a misspelled region, which refresh() warns on.
     */
    public static function closeNotification(string $id): self
    {
        return new self('close-notification', ['target' => $id]);
    }

    /**
     * Fills the open modal of the action keyed `$target`. Sent by MountedAction::fillData(), which
     * cuts the values to that action's fields.
     *
     * @internal
     *
     * @param  array<string, mixed>  $values
     */
    public static function fillModal(string $target, array $values): self
    {
        return new self('fill-modal', ['target' => $target, 'values' => $values]);
    }

    public function id(string $id): self
    {
        $this->id = $id;

        return $this;
    }

    /**
     * Appends the payload to the flashed channel, so several effects sent in one request stack in
     * order and arrive on the next response.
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
     * The effects the answer draws, taken out of the session: one sent while the answer was built
     * is drawn there, and left in the flash it would be drawn again on the next request.
     *
     * @internal
     *
     * @return list<array<string, mixed>>
     */
    public static function pull(): array
    {
        /** @var list<array<string, mixed>> $pulled */
        $pulled = session()->pull(self::FLASH_KEY, []);

        return $pulled;
    }

    /**
     * Refused where it is written rather than on the client, where the stack trace is gone.
     * Stricter than Livewire on purpose.
     *
     * @internal
     */
    public static function assertValidEventName(string $name): void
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
