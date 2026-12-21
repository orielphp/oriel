<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Columns\Summarizers;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Number;
use Oriel\Oriel\Schema\Concerns\Configurable;
use Oriel\Oriel\Schema\Concerns\EvaluatesClosures;
use Oriel\Oriel\Schema\Concerns\HasExtraAttributes;

/**
 * A column summary: one aggregate over the table's filtered record set, rendered in the footer
 * under its own column.
 *
 * Directly instantiable, as in v5, because `Summarizer::make()->using($closure)` is the
 * custom-aggregate escape hatch; the four subclasses are the built-ins.
 *
 * A summarizer formats itself, as in v5: it carries its own numeric(), money(), prefix() and
 * suffix() rather than borrowing the column's formatStateUsing slot. That slot injects `state`,
 * `record` and `column`, and a summary has no record, so reusing it would hand null to closures
 * that expect a model, and a Count could not be formatted differently from the text column above
 * it.
 *
 * A summarizer declares its aggregate expressions through aggregates(); the table merges every
 * expression across every column into one selectRaw per summary row and hands each summarizer its
 * slice back through reduce(). A using() summarizer declares none and runs its own round-trip. A
 * summarizer may declare several expressions, so Range's min and max ride along.
 */
class Summarizer
{
    use Configurable;
    use EvaluatesClosures;
    use HasExtraAttributes;

    protected string|Closure|null $label = null;

    protected ?Closure $using = null;

    protected bool $isNumeric = false;

    protected int|Closure|null $decimalPlaces = null;

    protected string|Closure|null $currency = null;

    protected string|Closure|null $locale = null;

    protected int|Closure $divideBy = 0;

    protected string|Closure|null $prefix = null;

    protected string|Closure|null $suffix = null;

    final public function __construct() {}

    public static function make(): static
    {
        $summarizer = new static;
        $summarizer->setUp();
        $summarizer->configure();

        return $summarizer;
    }

    /**
     * The subclass hook for its own defaults. Sum and Average call numeric() here, as in v5; Count
     * and Range do not.
     */
    protected function setUp(): void {}

    /**
     * On this summarizer's own element, the div that holds its label and value, where v5 binds its
     * base bag. Raw like the others. It resolves once, so a closure cannot read a record.
     *
     * @param  array<string, mixed>|Closure  $attributes
     */
    public function extraAttributes(array|Closure $attributes, bool $merge = false): static
    {
        return $this->pushExtraAttributes('root', $attributes, $merge);
    }

    /**
     * The bag as the entry carries it, or null when the author set none.
     *
     * @return array<string, mixed>|null
     */
    public function resolvedBag(): ?array
    {
        $this->refuseRecordReadingBag('root', 'summarizer');

        return $this->resolvedExtraAttributes('root') ?: null;
    }

    /** @return array<string, mixed> */
    protected function evaluationBag(): array
    {
        return ['summarizer' => $this];
    }

    public function label(string|Closure $label): static
    {
        $this->label = $label;

        return $this;
    }

    /**
     * The author's label, or null when unset. A null label makes a summary cell emit a bare scalar
     * rather than a `{label, value}` object, so unset must stay distinguishable from empty.
     */
    public function getLabel(): ?string
    {
        $label = $this->evaluate($this->label);

        return is_string($label) ? $label : null;
    }

    /**
     * A custom aggregate. The closure signature differs by data source, since the two share
     * nothing to hand a closure:
     *
     *     query()   mode: fn (Builder $query): mixed
     *     records() mode: fn (Collection $records): mixed (the filtered rows)
     *
     * A using() summarizer is not combinable, so it runs its own round-trip.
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
     * Formats the value through Number::format, as in v5. Every argument may be a Closure, resolved
     * when the summary is formatted; a summary has no record, so a closure asking for one is
     * refused by the evaluator.
     */
    public function numeric(int|Closure|null $decimalPlaces = null, string|Closure|null $locale = null): static
    {
        $this->isNumeric = true;
        $this->decimalPlaces = $decimalPlaces;
        $this->locale = $locale;
        $this->currency = null;

        return $this;
    }

    /**
     * Formats the value as currency through Number::currency. divideBy converts a minor-unit column
     * (cents) before formatting, as in v5. The parameters follow v5's order (currency, divideBy,
     * locale, decimalPlaces), identical on the column and the summarizer, so a positional decimal
     * count must be named: `money('USD', 0, decimalPlaces: 2)`.
     */
    public function money(string|Closure $currency = 'USD', int|Closure $divideBy = 0, string|Closure|null $locale = null, int|Closure|null $decimalPlaces = null): static
    {
        $this->isNumeric = false;
        $this->currency = $currency;
        $this->divideBy = $divideBy;
        $this->locale = $locale;
        $this->decimalPlaces = $decimalPlaces;

        return $this;
    }

    public function prefix(string|Closure|null $prefix): static
    {
        $this->prefix = $prefix;

        return $this;
    }

    public function suffix(string|Closure|null $suffix): static
    {
        $this->suffix = $suffix;

        return $this;
    }

    /**
     * The SQL aggregate expressions this summarizer needs, each a sprintf template taking the
     * grammar-wrapped column name. An empty list means not combinable: the table runs
     * summarizeQuery() for this one instead.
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
        return array_first($values);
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
     * The records() twin. A using() summarizer receives the whole filtered row Collection; a
     * built-in reduces the column's raw values.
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
     * The display string, or null when the aggregate produced nothing (an average over an empty
     * set). A null omits the key, and absence on the wire is what an empty summary cell means.
     */
    public function format(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        return $this->prefixText().$this->formatValue($value).$this->suffixText();
    }

    protected function prefixText(): string
    {
        $prefix = $this->evaluate($this->prefix);

        return is_string($prefix) ? $prefix : '';
    }

    protected function suffixText(): string
    {
        $suffix = $this->evaluate($this->suffix);

        return is_string($suffix) ? $suffix : '';
    }

    protected function formatValue(mixed $value): string
    {
        $places = $this->evaluate($this->decimalPlaces);
        $places = is_int($places) ? $places : null;
        $locale = $this->evaluate($this->locale);
        $locale = is_string($locale) ? $locale : null;

        if ($this->currency !== null) {
            $number = $this->toFloat($value);

            if ($number === null) {
                return $this->toString($value);
            }

            $divisor = $this->evaluate($this->divideBy);

            if (is_int($divisor) && $divisor > 0) {
                $number /= $divisor;
            }

            $currency = $this->evaluate($this->currency);

            return (string) Number::currency($number, is_string($currency) && $currency !== '' ? $currency : 'USD', $locale, $places);
        }

        if ($this->isNumeric) {
            $number = $this->toFloat($value);

            if ($number === null) {
                return $this->toString($value);
            }

            return (string) Number::format($number, $places, locale: $locale);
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
