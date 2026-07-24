<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Filters;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Oriel\Oriel\Schema\Concerns\EvaluatesClosures;

/**
 * The shared filter base (ADR-0030). Like a column, a filter is not a node: it
 * serializes into the table node's `filters` array through toArray(), and the
 * table's HasFilters concern drives its request resolution (parseValue and
 * defaultValue feed the whitelisted applied set) and its query application
 * (apply). The name mirrors Filament's own BaseFilter.
 */
abstract class BaseFilter
{
    use EvaluatesClosures;

    protected ?string $label = null;

    protected mixed $default = null;

    final protected function __construct(protected readonly string $name) {}

    public static function make(string $name): static
    {
        return new static($name);
    }

    public function label(?string $label): static
    {
        $this->label = $label;

        return $this;
    }

    /**
     * The filter's default state (Filament's HasDefaultState), applied whenever
     * the URL carries no verdict for the filter. A present-but-empty parameter
     * (`filter[name]=`) reads as explicitly cleared and overrides the default
     * (ADR-0030 D2, the explicit-clear dialect).
     */
    public function default(mixed $default = true): static
    {
        $this->default = $default;

        return $this;
    }

    public function name(): string
    {
        return $this->name;
    }

    /**
     * The normalized applied value for a raw, non-empty URL parameter, or null
     * when the value is out of vocabulary (ADR-0030 D2). Each type owns its own
     * whitelist here.
     */
    abstract public function parseValue(string $raw): mixed;

    /**
     * The normalized default applied value, or null when the filter carries no
     * usable default. The default passes the same per-type whitelist a request
     * value does, so a misdeclared default is dropped, never applied.
     */
    abstract public function defaultValue(): mixed;

    /**
     * Applies the filter's resolved value to the query. The (mutated) builder is
     * returned so rendering and the ADR-0022 resolution API share one applier.
     *
     * @param  Builder<covariant Model>  $query
     * @return Builder<covariant Model>
     */
    abstract public function apply(Builder $query, mixed $value): Builder;

    /**
     * Whether the in-memory record matcher (ADR-0022 D2) can express this
     * filter. A closure-backed or relationship-backed filter is Builder-bound,
     * so matchingKeys() on a records() table that declares one throws loudly
     * rather than silently over-matching (ADR-0030 D7).
     */
    abstract public function supportsInMemory(): bool;

    /**
     * The in-memory twin of apply() for a records() array source. Only called
     * when supportsInMemory() is true.
     *
     * @param  array<string, mixed>  $record
     */
    abstract public function matchesRecord(array $record, mixed $value): bool;

    /**
     * Whether apply() participates even when the filter is unset, receiving a
     * null value. Only a ternary with a custom blank branch opts in (ADR-0030
     * D3, matching Filament's composed closure).
     */
    public function appliesWhenAbsent(): bool
    {
        return false;
    }

    /**
     * The filter's wire object (ADR-0030 D7): presentation only, never a
     * closure. The applied value is added by the table.
     *
     * @return array<string, mixed>
     */
    abstract public function toArray(): array;

    protected function resolvedLabel(): string
    {
        return $this->label ?? Str::headline($this->name);
    }

    /**
     * The shared wire tail: the hasDefault marker rides any defaulted filter so
     * the client writes the explicit-clear form instead of deleting the
     * parameter (ADR-0030 D4).
     *
     * @param  array<string, mixed>  $wire
     * @return array<string, mixed>
     */
    protected function withDefaultMarker(array $wire): array
    {
        if ($this->defaultValue() !== null) {
            $wire['hasDefault'] = true;
        }

        return $wire;
    }
}
