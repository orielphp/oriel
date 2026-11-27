<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Support;

use Illuminate\Support\Str;

/**
 * v5's label for an unlabelled component: the last segment of its name, kebab cased, spaced and
 * capitalised ("address.postal_code" reads "Postal code"). A field derives it from its name, and a
 * column or entry from its name less the last segment (v5 drops the related attribute first).
 */
final class DerivedLabel
{
    public static function fromName(string $name): string
    {
        return (string) Str::of($name)->afterLast('.')->kebab()->replace(['-', '_'], ' ')->ucfirst();
    }
}
