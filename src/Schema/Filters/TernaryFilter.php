<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Filters;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A ternary filter: true, false or blank on a real column. The URL vocabulary is
 * `filter[name][value]=1`, `=0` or absent, as in v5. The default mapping is a boolean column
 * (where(attribute, true/false)); nullable() swaps to whereNotNull and whereNull; queries()
 * replaces the mapping with three request-time closures. It extends the base directly rather
 * than SelectFilter, whose v5 topology exists for form-field reuse Oriel lacks.
 */
final class TernaryFilter extends BaseFilter
{
    private string|Closure|null $attribute = null;

    private bool|Closure $nullable = false;

    private string|Closure|null $trueLabel = null;

    private string|Closure|null $falseLabel = null;

    private string|Closure|null $placeholder = null;

    private ?Closure $trueQuery = null;

    private ?Closure $falseQuery = null;

    private ?Closure $blankQuery = null;

    /** The real column the mapping applies to, defaulting to the filter name, as in v5. */
    public function attribute(string|Closure|null $attribute): self
    {
        $this->attribute = $attribute;

        return $this;
    }

    /**
     * Swaps to the nullable-column mapping: true is whereNotNull, false is whereNull (the
     * email_verified_at shape).
     */
    public function nullable(bool|Closure $condition = true): self
    {
        $this->nullable = $condition;

        return $this;
    }

    /**
     * Replaces the column mapping with three request-time closures, each injected with `query` and
     * `data` or `state` carrying ['value' => ?bool]. The blank closure, when given, runs while the
     * filter is unset, as in v5.
     */
    public function queries(Closure $true, Closure $false, ?Closure $blank = null): self
    {
        $this->trueQuery = $true;
        $this->falseQuery = $false;
        $this->blankQuery = $blank;

        return $this;
    }

    public function trueLabel(string|Closure|null $label): self
    {
        $this->trueLabel = $label;

        return $this;
    }

    public function falseLabel(string|Closure|null $label): self
    {
        $this->falseLabel = $label;

        return $this;
    }

    public function placeholder(string|Closure|null $placeholder): self
    {
        $this->placeholder = $placeholder;

        return $this;
    }

    public function column(): string
    {
        $attribute = $this->evaluate($this->attribute);

        return is_string($attribute) && $attribute !== '' ? $attribute : $this->name;
    }

    public function getTrueLabel(): string
    {
        return $this->labelOr($this->trueLabel, 'tables.boolean_true');
    }

    public function getFalseLabel(): string
    {
        return $this->labelOr($this->falseLabel, 'tables.boolean_false');
    }

    private function labelOr(string|Closure|null $label, string $chromeKey): string
    {
        $resolved = $this->evaluate($label);

        return is_string($resolved) && $resolved !== '' ? $resolved : $this->chrome($chromeKey);
    }

    private function isNullable(): bool
    {
        return (bool) $this->evaluate($this->nullable);
    }

    /** v5's "{indicator}: {true or false label}". */
    #[\Override]
    protected function defaultIndicators(mixed $applied, array $state): array
    {
        return match ($applied) {
            '1' => [$this->prefixedIndicator($state, $this->getTrueLabel())],
            '0' => [$this->prefixedIndicator($state, $this->getFalseLabel())],
            default => [],
        };
    }

    #[\Override]
    protected function parseTypedState(array $raw): mixed
    {
        $value = $raw['value'] ?? null;

        // '0' is a real value, compared strictly rather than through empty() or truthiness, which
        // would swallow it.
        return $value === '1' || $value === '0' ? $value : null;
    }

    #[\Override]
    protected function typedWireValue(mixed $applied): array
    {
        return is_string($applied) && $applied !== '' ? ['value' => $applied] : [];
    }

    #[\Override]
    public function defaultValue(): mixed
    {
        return match ($this->default) {
            true => '1',
            false => '0',
            default => null,
        };
    }

    #[\Override]
    public function apply(Builder $query, mixed $value): Builder
    {
        if ($this->trueQuery !== null && $this->falseQuery !== null) {
            return $this->applyCustomQueries($query, $value);
        }

        if ($value !== '1' && $value !== '0') {
            return $query;
        }

        $truthy = $value === '1';

        if ($this->isNullable()) {
            return $truthy
                ? $query->whereNotNull($this->column())
                : $query->whereNull($this->column());
        }

        return $query->where($this->column(), $truthy);
    }

    /**
     * @param  Builder<covariant Model>  $query
     * @return Builder<covariant Model>
     */
    private function applyCustomQueries(Builder $query, mixed $value): Builder
    {
        $bool = match ($value) {
            '1' => true,
            '0' => false,
            default => null,
        };

        $closure = match ($bool) {
            true => $this->trueQuery,
            false => $this->falseQuery,
            null => $this->blankQuery,
        };

        if ($closure === null) {
            return $query;
        }

        $data = ['value' => $bool];

        return $this->evaluateBuilder($closure, [
            'query' => $query,
            'data' => $data,
            'state' => $data,
        ], $query, sprintf('ternary filter "%s"', $this->name));
    }

    #[\Override]
    public function appliesWhenAbsent(): bool
    {
        return $this->blankQuery !== null;
    }

    #[\Override]
    public function supportsInMemory(): bool
    {
        return $this->trueQuery === null;
    }

    #[\Override]
    public function matchesRecord(array $record, mixed $value): bool
    {
        if ($value !== '1' && $value !== '0') {
            return true;
        }

        $truthy = $value === '1';
        $cell = $record[$this->column()] ?? null;

        if ($this->isNullable()) {
            return $truthy ? $cell !== null : $cell === null;
        }

        return (bool) $cell === $truthy;
    }

    #[\Override]
    public function toArray(): array
    {
        // The labels are node-owned translatable defaults: the boolean keys are the icon column's,
        // and the placeholder is the ternary key. They resolve here, so the renderer keeps English
        // only as a fallback.
        $wire = [
            'name' => $this->name,
            'label' => $this->resolvedLabel(),
            'type' => 'ternary',
            'trueLabel' => $this->getTrueLabel(),
            'falseLabel' => $this->getFalseLabel(),
            'placeholder' => $this->labelOr($this->placeholder, 'tables.ternary_placeholder'),
        ];

        return $this->withSharedWire($wire);
    }
}
