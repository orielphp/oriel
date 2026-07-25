<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Support;

use InvalidArgumentException;

/**
 * The placeholder rules a table action's url, action, or string prefill obeys,
 * one case per registration context: a row action may carry {key} and nothing
 * else (ADR-0012 D4), a toolbar action acts on the whole table or a selection
 * and so may carry no placeholder at all (ADR-0019 D1).
 *
 * The rules live here because they are applied twice against the same value
 * (ADR-0017 amendment 2026-07-25): once at registration for a literal string,
 * where failing fast is the better authoring signal, and once at serialization
 * for the string a Closure resolves to, which registration cannot see.
 */
enum PlaceholderScope
{
    case Row;

    case Toolbar;

    public function assert(string $value): void
    {
        match ($this) {
            self::Row => $this->assertOnlyKey($value),
            self::Toolbar => $this->assertNone($value),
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
}
