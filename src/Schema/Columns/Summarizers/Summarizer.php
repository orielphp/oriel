<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Columns\Summarizers;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Number;
use Oriel\Oriel\Schema\Concerns\Configurable;
use Oriel\Oriel\Schema\Concerns\EvaluatesClosures;

/**
 * A column summary (ADR-0034 S1-S3): one aggregate over the table's filtered
 * record set, rendered in the footer region under its own column.
 *
 * This base class is directly instantiable, matching Filament v5, because
 * `Summarizer::make()->using($closure)` is the custom-aggregate escape hatch
 * (S3b). The four named subclasses are the built-ins.
 *
 * A summarizer formats ITSELF (S3a, the verified v5 shape): it carries its own
 * numeric()/money()/prefix()/suffix() rather than borrowing the column's
 * formatStateUsing slot. That is not merely convention. formatStateUsing's
 * injection set is `state`, `record`, `column`, and a summary has no record, so
 * reusing the column's slot would hand null to author closures that legitimately
 * expect a model, and would make it impossible to format a Count differently
 * from the text column it sits beneath.
 *
 * COMBINABILITY (S2a). A summarizer declares its aggregate expressions through
 * aggregates(); the table merges every declared expression across every column
 * into ONE selectRaw per summary row and hands each summarizer its own slice
 * back through reduce(). A summarizer with a using() closure declares no
 * expressions and runs its own round-trip instead, which is the cost S3b
 * accepted. Unlike Filament, Range does fold into the combined select: a
 * summarizer may declare more than one expression, so min and max ride along
 * rather than forcing a second query.
 */
class Summarizer
{
    use Configurable;
    use EvaluatesClosures;

    protected ?string $label = null;

    protected ?Closure $using = null;

    protected bool $isNumeric = false;

    protected ?int $decimalPlaces = null;

    protected ?string $currency = null;

    /** The formatting locale, or null for the application's own (ADR-0049 D8). */
    protected ?string $locale = null;

    protected int $divideBy = 0;

    protected ?string $prefix = null;

    protected ?string $suffix = null;

    final public function __construct() {}

    public static function make(): static
    {
        $summarizer = new static;
        $summarizer->setUp();
        $summarizer->configure();

        return $summarizer;
    }

    /**
     * The subclass hook for its own defaults. Sum and Average call numeric()
     * here, exactly as Filament v5's do; Count and Range deliberately do not.
     */
    protected function setUp(): void {}

    public function label(string $label): static
    {
        $this->label = $label;

        return $this;
    }

    /**
     * The author's label, or null when they set none. A null label is what makes
     * a summary cell emit a bare scalar rather than a `{label, value}` object
     * (ADR-0034 S4a), so "unset" has to stay distinguishable from "empty".
     */
    public function getLabel(): ?string
    {
        return $this->label;
    }

    /**
     * A custom aggregate (ADR-0034 S3b). The closure signature DIFFERS by data
     * source, which is unique in Oriel and deliberate: the two sources share
     * nothing to hand a closure.
     *
     *   query()   mode: fn (Builder $query): mixed      (the v5 signature)
     *   records() mode: fn (Collection $records): mixed (the filtered rows)
     *
     * A using() summarizer is not combinable, so it leaves the single combined
     * select and runs its own round-trip.
     */
    public function using(Closure $using): static
    {
        $this->using = $using;

        return $this;
    }

    public function hasCustomAggregate(): bool
    {
        return $this->using !== null;
    }

    /**
     * Formats the value through Number::format, matching Filament v5's numeric()
     * on the shared formatting trait.
     */
    public function numeric(?int $decimalPlaces = null, ?string $locale = null): static
    {
        $this->isNumeric = true;
        $this->decimalPlaces = $decimalPlaces;
        $this->locale = $locale;
        $this->currency = null;

        return $this;
    }

    /**
     * Formats the value as currency through Number::currency. divideBy converts
     * a minor-unit column (cents) before formatting, as v5's does.
     *
     * BREAKING as of ADR-0049 D8, elected deliberately. This shipped without
     * v5's `locale` parameter, which sits THIRD in v5's own signature
     * (currency, divideBy, locale, decimalPlaces, identical on the column and
     * the summarizer, verified at v5.7.5). ADR-0049 added money() to the shared
     * text-display concern, and shipping two money() methods whose third
     * argument meant different things is a trap an author hits exactly once, so
     * locale is inserted in v5's position rather than appended. A positional
     * `money('USD', 0, 2)` now reads 2 as a locale and must become
     * `money('USD', 0, decimalPlaces: 2)`.
     */
    public function money(string $currency = 'USD', int $divideBy = 0, ?string $locale = null, ?int $decimalPlaces = null): static
    {
        $this->isNumeric = false;
        $this->currency = $currency;
        $this->divideBy = $divideBy;
        $this->locale = $locale;
        $this->decimalPlaces = $decimalPlaces;

        return $this;
    }

    public function prefix(?string $prefix): static
    {
        $this->prefix = $prefix;

        return $this;
    }

    public function suffix(?string $suffix): static
    {
        $this->suffix = $suffix;

        return $this;
    }

    /**
     * The SQL aggregate expressions this summarizer needs, each a sprintf
     * template taking the grammar-wrapped column name. An empty list means "not
     * combinable": the table runs summarizeQuery() for this one instead.
     *
     * @return list<string>
     */
    public function aggregates(): array
    {
        return $this->using !== null ? [] : $this->aggregateExpressions();
    }

    /**
     * @return list<string>
     */
    protected function aggregateExpressions(): array
    {
        return [];
    }

    /**
     * Turns the aggregate results (in aggregates() order) into the summary
     * value, before formatting.
     *
     * @param  list<mixed>  $values
     */
    public function reduce(array $values): mixed
    {
        return $values[0] ?? null;
    }

    /**
     * The non-combinable path: this summarizer's own round-trip. Only a using()
     * summarizer reaches this, since every built-in declares expressions.
     *
     * @param  Builder<covariant \Illuminate\Database\Eloquent\Model>  $query
     */
    public function summarizeQuery(Builder $query, string $key): mixed
    {
        if ($this->using === null) {
            return null;
        }

        return $this->evaluate($this->using, ['query' => $query, 'attribute' => $key, 'summarizer' => $this]);
    }

    /**
     * The records() twin (ADR-0034 S2b). A using() summarizer receives the whole
     * filtered row Collection; a built-in reduces the column's raw values.
     *
     * @param  Collection<int, array<string, mixed>>  $records
     */
    public function summarizeRecords(Collection $records, string $key): mixed
    {
        if ($this->using !== null) {
            return $this->evaluate($this->using, ['records' => $records, 'attribute' => $key, 'summarizer' => $this]);
        }

        $values = [];

        foreach ($records as $record) {
            $values[] = $record[$key] ?? null;
        }

        return $this->reduceRecords($values);
    }

    /**
     * @param  list<mixed>  $values  every row's raw value for this column
     */
    protected function reduceRecords(array $values): mixed
    {
        return null;
    }

    /**
     * The display string, or null when the aggregate produced nothing (an
     * average over an empty set). A null formats to null so the table omits the
     * key entirely, per ADR-0002 minimisation: absence on the wire is what an
     * empty summary cell means, and nothing is emitted to say so.
     */
    public function format(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        return $this->prefix.$this->formatValue($value).$this->suffix;
    }

    protected function formatValue(mixed $value): string
    {
        if ($this->currency !== null) {
            $number = $this->toFloat($value);

            if ($number === null) {
                return $this->toString($value);
            }

            if ($this->divideBy > 0) {
                $number /= $this->divideBy;
            }

            return (string) Number::currency($number, $this->currency, $this->locale, $this->decimalPlaces);
        }

        if ($this->isNumeric) {
            $number = $this->toFloat($value);

            if ($number === null) {
                return $this->toString($value);
            }

            return (string) Number::format($number, $this->decimalPlaces, locale: $this->locale);
        }

        return $this->toString($value);
    }

    protected function toFloat(mixed $value): ?float
    {
        return match (true) {
            is_int($value), is_float($value) => (float) $value,
            is_string($value) && is_numeric($value) => (float) $value,
            default => null,
        };
    }

    /**
     * The numerically usable subset of a column's raw values. A null, a blank,
     * or a non-numeric string is skipped rather than coerced to zero, so an
     * average is not silently dragged down by empty rows.
     *
     * @param  list<mixed>  $values
     * @return list<float>
     */
    protected function numbersIn(array $values): array
    {
        $numbers = [];

        foreach ($values as $value) {
            $number = $this->toFloat($value);

            if ($number !== null) {
                $numbers[] = $number;
            }
        }

        return $numbers;
    }

    protected function toString(mixed $value): string
    {
        return match (true) {
            is_string($value) => $value,
            is_int($value), is_float($value) => (string) $value,
            is_bool($value) => $value ? '1' : '0',
            default => '',
        };
    }
}
