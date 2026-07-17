<?php

declare(strict_types=1);

namespace Oriel\Oriel\Effects;

use Oriel\Oriel\Schema\Components\Action;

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
