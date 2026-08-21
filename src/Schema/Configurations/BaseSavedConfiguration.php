<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Configurations;

use InvalidArgumentException;

/**
 * The shared base for a NAMED, STORED, RE-SELECTABLE configuration (ADR-0069).
 *
 * Like a filter or a column, this is not a node: it serializes into its host
 * node's own array through toArray(), and the host's concern drives everything
 * request-shaped. The base owns the identity, the label, the two scope flags and
 * the serialization spine; the PAYLOAD is the subclass's, because that is the one
 * part two consumers do not share.
 *
 * WHY A BASE CLASS RATHER THAN ONE CLASS (the D4 verdict, elected against the
 * recommendation to file the second consumer instead). the consumer runs both of its
 * consumers through ONE table: `searches` holds a saved view and an export
 * layout in the same row, discriminated by a `type` column, and a 2017 migration
 * dropped a separate `export_layouts` table to merge them. So the split here is
 * placed exactly where the consumer's own discriminator sits, which is the best
 * available evidence that the line is in the right place.
 *
 * THE RISK IS RECORDED RATHER THAN HIDDEN: only ONE subclass ships, so this
 * abstraction is validated by a single consumer. The named export layout that
 * would be the second is filed (ADR-0069 D4) and its blocker is not this
 * plumbing at all: it sits behind the L-sized `ImportAction`/`ExportAction` row,
 * whose execution the fifth election's rejection sweep correctly calls ordinary
 * Laravel. What the filing asserts about THIS class is narrow and checkable: a
 * second consumer needs a payload and nothing else, because the identity, the
 * label, the scope flags, the endpoint declarations and the authorization
 * boundary are all already here or in the shared concern beside it.
 *
 * Filament v5 has NOTHING to port. Verified at v5.7.6 (`filamentphp/filament`,
 * `e220b31`): no saved view, no preset, no saved filter set anywhere in the
 * monorepo's package source or its documentation trees. Two ecosystem plugins fill the gap
 * (`yarmat/filament-table-presets`, `archilex/filament-filter-sets`), which is
 * ecosystem rather than core and is not a naming source under rule 1.
 */
abstract class BaseSavedConfiguration
{
    protected bool $shared = false;

    protected bool $isDefault = false;

    /**
     * The key is the configuration's identity, and it is the value that travels
     * in a URL: as the `view` parameter that applies it, and substituted into
     * the host's delete endpoint. Both of those are why it is bounded here
     * rather than trusted.
     */
    final protected function __construct(
        protected readonly string $key,
        protected readonly string $label,
    ) {
        if ($key === '') {
            throw new InvalidArgumentException('A saved configuration needs a key: it is the identity that travels in the URL that applies it.');
        }

        // The same refusal `queryStringIdentifier()` makes, for the same reason:
        // a bracket would nest a second level under a key the reader below never
        // looks beneath. The other two are what would break the URL that
        // carries it.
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
     * Marks the configuration as visible to readers other than its owner.
     *
     * The flag is DESCRIPTIVE here rather than an authorization decision: the
     * application decided who may see this when it chose to hand it to the
     * builder at all, and it decides who may change it through the host's
     * authorization closure. What this flag does is tell the reader, because a
     * configuration that other people can see reads differently from a private
     * one and deleting one is a different act.
     *
     * The consumer's own version of this flag is where the reason to keep
     * authorization separate came from: the consumer authorizes an update or delete as
     * `owner || shared` (`UpdateSettings.php:10-13`), so ANY reader may rename
     * or delete somebody else's shared view, and its export-layout twin adds a
     * role check the saved-view twin skips. Two write sites, two strengths, one
     * of them surprising. Nothing here can prevent that in an application, but
     * making the flag descriptive and the authorization declared keeps them from
     * being confused for each other.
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
     * Marks the configuration as the reader's default, applied on arrival when
     * the request carries no state of its own (ADR-0069 D5).
     *
     * This is the whole of what ships in place of session persistence, and it is
     * a better answer than a session copy for the reason the parity row's new
     * reason states: it is addressable, shareable and visible, where a session
     * copy is none of the three. What stays refused is an automatic write on
     * every state change, which is the invisible second source of truth.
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
     * Canonical minimisation, the same as every other builder: the two flags are
     * omitted when false, and the subclass's payload contributes only the keys
     * it actually has.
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
     * The part two consumers do not share. A saved view contributes its column
     * state; an export layout would contribute its ordered column list.
     *
     * The stored PARAMETERS are deliberately not here, and that is the security
     * half of the D1 as-built refinement: they never reach the client at all,
     * because a view is applied as `?view=<key>` and the server expands it. So
     * no stored parameter string is ever handed to the renderer to navigate on,
     * which matters because the renderer has no URL scheme allow-list at any
     * site today (the security audit's L1).
     *
     * @return array<string, mixed>
     */
    abstract protected function payload(): array;
}
