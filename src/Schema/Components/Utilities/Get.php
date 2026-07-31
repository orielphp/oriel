<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Utilities;

use Oriel\Oriel\Schema\Support\FormState;
use Oriel\Oriel\Schema\Support\StatePath;

/**
 * Reads another field's current value inside a schema closure (ADR-0048).
 *
 * Named and shaped after Filament v5's `Filament\Schemas\Components\Utilities\Get`
 * (verified at v5.7.4), so `visible(fn (Get $get) => $get('type') === 'company')`
 * is the same sentence in both frameworks.
 *
 * A PATH IS RELATIVE BY DEFAULT, exactly as v5's is, and this record initially got
 * that wrong. `$isAbsolute` was first dismissed here as an inert control on the
 * reasoning that every Oriel state path is already absolute, which is true of the
 * STATE and beside the point for the CLOSURE: a condition written inside a repeater
 * item has to name a sibling in its own row, and it cannot, because the row index
 * is not knowable when the schema is authored. Relative resolution is what makes
 * `$get('kind')` inside `lines.2.hourly_rate` mean `lines.2.kind`, which is the only
 * spelling an author can write. Building the demo is what falsified the original
 * reading, and it is recorded rather than quietly fixed.
 *
 * At the top level the two are identical, since the prefix is empty, so the common
 * `$get('type')` reads the same either way.
 *
 * Reading a path no field owns returns null rather than throwing. A condition naming
 * a field that a previous condition has already hidden is the ordinary case, not an
 * error, and null is falsy, so a chain of dependent conditions collapses in the
 * direction an author expects.
 */
final readonly class Get
{
    public function __construct(
        private FormState $state,
        private string $prefix = '',
    ) {}

    public function __invoke(string $path = '', bool $isAbsolute = false): mixed
    {
        return $this->state->get(StatePath::resolve($this->prefix, $path, $isAbsolute));
    }
}
