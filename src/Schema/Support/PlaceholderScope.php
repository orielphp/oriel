<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Support;

use InvalidArgumentException;

/**
 * The placeholder rules a component's url, action or string prefill obeys, one case per context: a
 * row action may carry {key} and nothing else, a toolbar action acts on the whole table or a
 * selection and may carry none, and a standalone display node has no record in scope.
 *
 * `Toolbar` and `Standalone` enforce the same rule but stay separate, because the case is the
 * context and the message is what the author reads.
 *
 * Applied twice against the same value: at registration for a literal string, where failing fast
 * is the better signal, and at serialization for what a Closure resolves to.
 */
enum PlaceholderScope
{
    /**
     * The one placeholder any scope permits, spelled once. A caller needing the token present
     * rather than merely permitted (a per-row options url) checks against this.
     */
    public const string KEY_PLACEHOLDER = '{key}';

    case Row;

    case Toolbar;

    case Standalone;

    /** An action drawn in every item of a repeater or builder, which names no row to substitute. */
    case Item;

    public function assert(string $value): void
    {
        match ($this) {
            self::Row => $this->assertOnlyKey($value),
            self::Toolbar => $this->assertNone($value),
            self::Standalone => $this->assertNoneStandalone($value),
            self::Item => $this->assertNoneItem($value),
        };
    }

    private function assertOnlyKey(string $value): void
    {
        preg_match_all('/\{(\w+)\}/', $value, $matches);

        foreach ($matches[1] as $token) {
            if ($token !== 'key') {
                throw new InvalidArgumentException(sprintf(
                    'A row action may only use the {key} placeholder, but "%s" uses {%s}.',
                    $value,
                    $token,
                ));
            }
        }
    }

    private function assertNone(string $value): void
    {
        if (preg_match('/\{(\w+)\}/', $value, $matches) === 1) {
            throw new InvalidArgumentException(sprintf(
                'A toolbar action acts on the whole table or a selection, not a single row, so it cannot use the {%s} placeholder in "%s".',
                $matches[1],
                $value,
            ));
        }
    }

    private function assertNoneStandalone(string $value): void
    {
        if (preg_match('/\{(\w+)\}/', $value, $matches) === 1) {
            throw new InvalidArgumentException(sprintf(
                'There is no record in scope here, so nothing can substitute the {%s} placeholder in "%s".',
                $matches[1],
                $value,
            ));
        }
    }

    private function assertNoneItem(string $value): void
    {
        if (preg_match('/\{(\w+)\}/', $value, $matches) === 1) {
            throw new InvalidArgumentException(sprintf(
                'An item action is drawn once and shared by every item, so nothing can substitute the {%s} placeholder in "%s". The handler reads the item from the request, through MountedItem.',
                $matches[1],
                $value,
            ));
        }
    }
}
