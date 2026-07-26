<?php

declare(strict_types=1);

namespace Oriel\Oriel\Effects;

use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Region;

/**
 * A one-shot client transition raised while handling a request (ADR-0018). Like
 * a Notification it is not a schema node: send() appends it to a flashed session
 * channel the package auto-shares to Inertia beside the notifications, and the
 * client processes each effect once by id.
 *
 * The channel is general; v1 speaks the modal vocabulary: open a modal from a
 * built action, close the top modal, or clear the whole stack.
 */
final class Effect
{
    public const string FLASH_KEY = 'oriel::effects';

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
