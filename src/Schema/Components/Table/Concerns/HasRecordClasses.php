<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use Closure;
use Illuminate\Support\Arr;
use InvalidArgumentException;

/**
 * v5's recordClasses(), with all its forms, including the conditional class array (`['class' =>
 * $condition]`). Resolved server side through Laravel's Arr::toCssClasses(), the normaliser v5's
 * Blade compiles to, so one class string reaches the wire.
 */
trait HasRecordClasses
{
    /** @var array<string|int, bool|string>|string|Closure|null */
    private array|string|Closure|null $recordClasses = null;

    /**
     * A string, a conditional array, a closure returning either (it receives the record), or null.
     *
     * @param  array<string|int, bool|string>|string|Closure|null  $classes
     */
    public function recordClasses(array|string|Closure|null $classes): static
    {
        $this->recordClasses = $classes;

        return $this;
    }

    /**
     * Arr::toCssClasses() is what Blade's @class() compiles to; Arr::wrap() makes a bare string
     * legal, as in v5.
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
     * The value becomes a reserved wire key, so an object or nested array is refused by name
     * rather than rendered as "Array".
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
