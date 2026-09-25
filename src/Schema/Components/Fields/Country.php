<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Oriel\Oriel\Schema\Support\Countries;

/**
 * A factory returning a configured Select, so the wire says `select` and the renderer knows
 * nothing about countries. A factory because Select is final, and the whole Select surface stays
 * available. It sets the options and nothing else: propUnless() cannot unset a stored prop, so a
 * preset `searchable` would make the author's `searchable(false)` a silent no-op. The value is an
 * uppercase ISO 3166-1 alpha-2 code; validate with `Rule::in(Countries::codes())`.
 */
final class Country
{
    /**
     * Every ISO 3166-1 alpha-2 code, labelled in the reader's language. Curate with
     * `Countries::only()`/`except()`; add `->searchable()` unless the list is short.
     */
    public static function make(string $name, ?string $locale = null): Select
    {
        return Select::make($name)->options(Countries::options($locale));
    }
}
