<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Oriel\Oriel\Schema\Support\Countries;

/**
 * A factory returning a configured Select, so the wire says `select` and the renderer knows
 * nothing about countries. A factory because Select is final, and the whole Select surface stays
 * available. Searchable by default, since the full list runs to some 250 entries; the author's
 * `searchable(false)` unsets it. The value is an uppercase ISO 3166-1 alpha-2 code, held to the
 * options by the derived `in` rule.
 */
final class Country
{
    /**
     * Every ISO 3166-1 alpha-2 code, labelled in the reader's language. Curate with
     * `Countries::only()`/`except()`.
     */
    public static function make(string $name, ?string $locale = null): Select
    {
        return Select::make($name)->options(Countries::options($locale))->searchable();
    }
}
