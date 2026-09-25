<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Configurations;

use InvalidArgumentException;

/**
 * The shared base for a named, stored, re-selectable configuration.
 *
 * Like a filter or a column, it is not a node: it serializes into its host node's array through
 * toArray(), and the host's concern drives everything request-shaped. The base owns the identity,
 * label, two scope flags and serialization spine; the payload is the subclass's, the one part two
 * consumers do not share.
 *
 * The split sits where consumers discriminate: an application commonly stores saved views and
 * export layouts in one table with a `type` column. Only one subclass ships, so this abstraction
 * has a single consumer; a second (a named export layout) needs a payload and nothing else.
 *
 * v5 has nothing to port: no saved view, preset or saved filter set in its packages or docs.
 * Ecosystem plugins fill the gap, which is not a naming source.
 */
abstract class BaseSavedConfiguration
{
    protected bool $shared = false;

    protected bool $isDefault = false;

    /**
     * The key is the configuration's identity and travels in a URL, as the `view` parameter that
     * applies it and substituted into the host's delete endpoint, which is why it is bounded
     * rather than trusted.
     */
    final protected function __construct(
        protected readonly string $key,
        protected readonly string $label,
    ) {
        if ($key === '') {
            throw new InvalidArgumentException('A saved configuration needs a key: it is the identity that travels in the URL that applies it.');
        }

        // A bracket would nest a level the reader below never looks beneath, as
        // `queryStringIdentifier()` refuses; the other two would break the URL that carries it.
        foreach (['[', ']', '&', '='] as $forbidden) {
            if (str_contains($key, $forbidden)) {
                throw new InvalidArgumentException(sprintf(
                    'The saved configuration key "%s" is not usable: it travels in a query string, so it cannot contain "%s".',
                    $key,
                    $forbidden,
                ));
            }
        }

        if ($label === '') {
            throw new InvalidArgumentException('A saved configuration needs a label: an unnamed one cannot be told apart from another in the picker.');
        }
    }

    public static function make(string $key, string $label): static
    {
        return new static($key, $label);
    }

    public function key(): string
    {
        return $this->key;
    }

    /**
     * Marks the configuration as visible to readers other than its owner. Descriptive rather than
     * an authorization decision: the application decided who sees it when it handed it to the
     * builder, and decides who may change it through the host's authorization closure. The flag
     * tells the reader, because deleting a view others can see is a different act. Keeping the
     * flag descriptive and authorization declared stops the two being confused, the mistake behind
     * `owner || shared` write checks.
     */
    public function shared(bool $condition = true): static
    {
        $this->shared = $condition;

        return $this;
    }

    public function isShared(): bool
    {
        return $this->shared;
    }

    /**
     * Marks the configuration as the reader's default, applied on arrival when the request carries
     * no state of its own. This ships in place of session persistence: it is addressable,
     * shareable and visible, where a session copy is none of the three. An automatic write on
     * every state change, an invisible second source of truth, stays refused.
     */
    public function default(bool $condition = true): static
    {
        $this->isDefault = $condition;

        return $this;
    }

    public function isDefault(): bool
    {
        return $this->isDefault;
    }

    /**
     * Canonical minimisation: the two flags are omitted when false, and the payload contributes
     * only the keys it has.
     *
     * @return array<string, mixed>
     */
    final public function toArray(): array
    {
        $wire = ['key' => $this->key, 'label' => $this->label];

        if ($this->shared) {
            $wire['shared'] = true;
        }

        if ($this->isDefault) {
            $wire['default'] = true;
        }

        return [...$wire, ...$this->payload()];
    }

    /**
     * The part two consumers do not share: a saved view contributes its column state; an export
     * layout would contribute its ordered column list.
     *
     * The stored parameters are not here: they never reach the client, because a view is applied
     * as `?view=<key>` and the server expands it. So no stored parameter string is handed to the
     * renderer to navigate on, which matters because the renderer has no URL scheme allow-list.
     *
     * @return array<string, mixed>
     */
    abstract protected function payload(): array;
}
