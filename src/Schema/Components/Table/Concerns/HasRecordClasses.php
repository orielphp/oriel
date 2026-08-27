<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use Closure;
use Illuminate\Support\Arr;
use InvalidArgumentException;

/**
 * Per-record classes on a table row (ADR-0071), following Filament v5's
 * `Table\Concerns\HasRecordClasses` in name and accepted shapes.
 *
 * THE SHAPE IS WIDER THAN THE SIZING ASSUMED, and the fifth election's own
 * falsifier turned on it: v5's parameter is `array|string|Closure|null`, and the
 * array form is the CONDITIONAL class array (`array<string|int, bool|string>`,
 * the `Arr::toCssClasses()` shape where a string key is a class applied when its
 * value is truthy). That is declared in the property, the parameter and the
 * return docblocks, and the resolved value is spread straight into a Blade
 * `@class()` array beside v5's own conditional entries
 * (`Table/Concerns/HasRecordClasses.php:14,19,30-41` and
 * `resources/views/index.blade.php:2220-2225`, v5.7.6). v5's published docs show
 * only the plain-string return, so the shape is source-only.
 *
 * SUPPORTING IT DID NOT MAKE THE MEMBER LARGER, which is where the election's
 * falsifier and its consequence part company. The falsifier said the row becomes
 * M if the conditional shape must be supported; it must, and the row stayed S,
 * because Oriel resolves the closure SERVER side and Laravel already ships the
 * exact normaliser v5's Blade compiles to. The union collapses to one class
 * string before it reaches the wire, so the protocol gains one reserved key and
 * the renderer learns nothing new.
 */
trait HasRecordClasses
{
    /** @var array<string|int, bool|string>|string|Closure|null */
    private array|string|Closure|null $recordClasses = null;

    /**
     * Classes for a row, resolved per record (v5's `recordClasses()`).
     *
     * Every one of v5's four accepted forms works: a literal string, a literal
     * conditional array, a Closure returning either, and null for none. A
     * Closure is the ADR-0017 closure category and receives the record.
     *
     * @param  array<string|int, bool|string>|string|Closure|null  $classes
     */
    public function recordClasses(array|string|Closure|null $classes): static
    {
        $this->recordClasses = $classes;

        return $this;
    }

    /**
     * The resolved class string for one row, or null when there is nothing to
     * say.
     *
     * `Arr::toCssClasses()` is Laravel's own, and is exactly what Blade's
     * `@class()` compiles to, so the conditional array behaves here the way an
     * author who read v5's source would expect. `Arr::wrap()` mirrors v5's own
     * normalisation of the resolved value one step earlier, which is what makes
     * a bare string legal.
     */
    private function resolveRecordClasses(mixed $record): ?string
    {
        if ($this->recordClasses === null) {
            return null;
        }

        $resolved = $this->recordClasses instanceof Closure
            ? $this->evaluate($this->recordClasses, ['record' => $record])
            : $this->recordClasses;

        if ($resolved === null) {
            return null;
        }

        $classes = Arr::toCssClasses($this->normaliseRecordClasses($resolved));

        return $classes === '' ? null : $classes;
    }

    /**
     * Narrows a resolved value to the shape `Arr::toCssClasses()` accepts, and
     * refuses anything else by name.
     *
     * `Arr::wrap()` alone is what v5 does, and it is enough for v5 because a
     * Blade `@class()` array simply renders whatever it is handed. Here the
     * value crosses into a wire key on the ADR-0011 D3 reserved list, so a
     * closure that answered with an object or a nested array is a mistake worth
     * naming at serialization rather than a class attribute full of "Array".
     *
     * @return array<string|int, bool|int|string>
     */
    private function normaliseRecordClasses(mixed $resolved): array
    {
        $narrowed = [];

        foreach (Arr::wrap($resolved) as $key => $value) {
            if (! is_string($value) && ! is_bool($value) && ! is_int($value)) {
                throw new InvalidArgumentException(sprintf(
                    'recordClasses() resolved to a %s, but a class list holds strings, or class names keyed to booleans.',
                    get_debug_type($value),
                ));
            }

            $narrowed[$key] = $value;
        }

        return $narrowed;
    }
}
