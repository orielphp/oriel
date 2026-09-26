<?php

declare(strict_types=1);

namespace Oriel\Oriel\Exports;

use BackedEnum;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Columns\Concerns\CanAggregateRelatedModels;
use Oriel\Oriel\Schema\Concerns\Display\ResolvesDisplayState;
use Oriel\Oriel\Schema\Concerns\EvaluatesClosures;

/**
 * v5's ExportColumn: one column of the file, named by the attribute it reads (a dotted name walks a
 * relation, eager loaded), labelled, formatted, and enabled by default in the modal's column list.
 *
 * Values are written as formatted. A value beginning with `=`, `+`, `-` or `@` can be read as a
 * formula by spreadsheet software; preventFormulaInjection() prefixes a quote, as v5's does.
 */
class ExportColumn
{
    use CanAggregateRelatedModels;
    use EvaluatesClosures;
    use ResolvesDisplayState;

    /** The name, under the property CanAggregateRelatedModels reads. */
    public readonly string $key;

    private string|Closure|null $label = null;

    private bool|Closure $isEnabledByDefault = true;

    private bool|Closure $isHidden = false;

    private mixed $getStateUsing = null;

    private mixed $defaultState = null;

    private ?Closure $formatStateUsing = null;

    private int|Closure|null $characterLimit = null;

    private string|Closure|null $characterLimitEnd = null;

    private int|Closure|null $wordLimit = null;

    private string|Closure|null $wordLimitEnd = null;

    private string|Closure|null $prefix = null;

    private string|Closure|null $suffix = null;

    private bool $isListedAsJson = false;

    private bool|Closure $shouldPreventFormulaInjection = false;

    private ?Exporter $exporter = null;

    private ?Model $record = null;

    final public function __construct(string $name)
    {
        if ($name === '') {
            throw new InvalidArgumentException('An export column needs a name, passed to make().');
        }

        $this->key = $name;
    }

    public static function make(string $name): static
    {
        return new static($name);
    }

    public function label(string|Closure|null $label): static
    {
        $this->label = $label;

        return $this;
    }

    public function enabledByDefault(bool|Closure $condition): static
    {
        $this->isEnabledByDefault = $condition;

        return $this;
    }

    public function hidden(bool|Closure $condition = true): static
    {
        $this->isHidden = $condition;

        return $this;
    }

    public function visible(bool|Closure $condition = true): static
    {
        $this->isHidden = $condition instanceof Closure ? fn (): bool => ! $this->evaluate($condition, $this->bag()) : ! $condition;

        return $this;
    }

    /** v5's state(): a value, or a closure receiving the record. */
    public function state(mixed $state): static
    {
        $this->getStateUsing = $state;

        return $this;
    }

    public function getStateUsing(mixed $callback): static
    {
        return $this->state($callback);
    }

    public function default(mixed $state): static
    {
        $this->defaultState = $state;

        return $this;
    }

    public function formatStateUsing(?Closure $callback): static
    {
        $this->formatStateUsing = $callback;

        return $this;
    }

    public function limit(int|Closure|null $length = 100, string|Closure|null $end = '...'): static
    {
        $this->characterLimit = $length;
        $this->characterLimitEnd = $end;

        return $this;
    }

    public function words(int|Closure|null $words = 100, string|Closure|null $end = '...'): static
    {
        $this->wordLimit = $words;
        $this->wordLimitEnd = $end;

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

    /** A list value is written as JSON rather than joined with commas. */
    public function listAsJson(bool $condition = true): static
    {
        $this->isListedAsJson = $condition;

        return $this;
    }

    public function preventFormulaInjection(bool|Closure $condition = true): static
    {
        $this->shouldPreventFormulaInjection = $condition;

        return $this;
    }

    public function exporter(?Exporter $exporter): static
    {
        $this->exporter = $exporter;

        return $this;
    }

    public function record(?Model $record): static
    {
        $this->record = $record;

        return $this;
    }

    public function getName(): string
    {
        return $this->key;
    }

    public function getLabel(): string
    {
        $label = $this->evaluate($this->label, $this->bag());

        return is_string($label) ? $label : (string) Str::of($this->key)->beforeLast('.')->afterLast('.')->kebab()->replace(['-', '_'], ' ')->ucfirst();
    }

    public function isEnabledByDefault(): bool
    {
        return (bool) $this->evaluate($this->isEnabledByDefault, $this->bag());
    }

    public function isHidden(): bool
    {
        return (bool) $this->evaluate($this->isHidden, $this->bag());
    }

    /**
     * The relations a dotted name walks, eager loaded so a chunk costs one query per relation.
     *
     * @param  Builder<covariant Model>  $query
     * @return Builder<covariant Model>
     */
    public function applyEagerLoading(Builder $query): Builder
    {
        if ($this->getStateUsing !== null || ! $this->isPath($this->key)) {
            return $query;
        }

        $relation = Str::beforeLast($this->key, '.');

        return method_exists($query->getModel(), Str::before($relation, '.')) ? $query->with($relation) : $query;
    }

    public function getState(): mixed
    {
        $record = $this->record;

        $state = $this->getStateUsing !== null
            ? $this->evaluate($this->getStateUsing, $this->bag())
            : ($record === null ? null : $this->resolveRecordState($record, $this->key));

        if ($state instanceof Collection) {
            $state = $state->all();
        }

        return $state ?? $this->evaluate($this->defaultState, $this->bag());
    }

    /** The value written to the file for the current record. */
    public function getFormattedState(): mixed
    {
        $state = $this->getState();

        if (is_array($state)) {
            $state = array_map($this->formatState(...), $state);
            $state = $this->isListedAsJson ? json_encode($state) : implode(', ', array_map(static fn (mixed $value): string => is_scalar($value) ? (string) $value : '', $state));
        } else {
            $state = $this->formatState($state);
        }

        return (bool) $this->evaluate($this->shouldPreventFormulaInjection, $this->bag()) ? self::neutralizeFormula($state) : $state;
    }

    private function formatState(mixed $state): mixed
    {
        $state = $this->formatStateUsing === null ? $state : $this->evaluate($this->formatStateUsing, [...$this->bag(), 'state' => $state]);

        if ($state instanceof BackedEnum) {
            $state = $state->value;
        }

        $limit = $this->evaluate($this->characterLimit, $this->bag());

        if (is_int($limit) && is_scalar($state)) {
            $end = $this->evaluate($this->characterLimitEnd, $this->bag());
            $state = Str::limit((string) $state, $limit, is_string($end) ? $end : '...');
        }

        $words = $this->evaluate($this->wordLimit, $this->bag());

        if (is_int($words) && is_scalar($state)) {
            $end = $this->evaluate($this->wordLimitEnd, $this->bag());
            $state = Str::words((string) $state, $words, is_string($end) ? $end : '...');
        }

        $prefix = $this->evaluate($this->prefix, $this->bag());
        $suffix = $this->evaluate($this->suffix, $this->bag());

        if (is_string($prefix) && $prefix !== '' && (is_scalar($state) || $state === null)) {
            $state = $prefix.$state;
        }

        if (is_string($suffix) && $suffix !== '' && (is_scalar($state) || $state === null)) {
            $state = $state.$suffix;
        }

        return $state;
    }

    /**
     * v5's rule: a quote before a formula trigger, except a signed number, which a spreadsheet reads
     * as a number.
     */
    private static function neutralizeFormula(mixed $state): mixed
    {
        if (! is_string($state) || $state === '') {
            return $state;
        }

        if (in_array($state[0], ['-', '+'], true) && is_numeric($state)) {
            return $state;
        }

        return in_array($state[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$state : $state;
    }

    /** @return array<string, mixed> */
    private function bag(): array
    {
        return [
            'record' => $this->record,
            'column' => $this,
            'exporter' => $this->exporter,
            'options' => $this->exporter?->getOptions() ?? [],
        ];
    }
}
