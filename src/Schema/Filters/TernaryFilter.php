<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Filters;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A ternary filter (ADR-0030 D3): true, false, or blank on a real column. The
 * URL vocabulary is `filter[name][value]=1`, `=0`, or absent, matching both
 * Filament's own select state and the field name it reads it under (ADR-0051
 * D1/D4a).
 * The default mapping is the boolean column (where(attribute, true/false));
 * nullable() swaps to whereNotNull/whereNull; queries() replaces the mapping
 * with three request-time closures. Extends the shared base directly rather
 * than SelectFilter (Filament's topology exists for form-field reuse Oriel
 * does not have).
 */
final class TernaryFilter extends BaseFilter
{
    private ?string $attribute = null;

    private bool $nullable = false;

    private ?string $trueLabel = null;

    private ?string $falseLabel = null;

    private ?string $placeholder = null;

    private ?Closure $trueQuery = null;

    private ?Closure $falseQuery = null;

    private ?Closure $blankQuery = null;

    /**
     * The real column the mapping applies to. It defaults to the filter name,
     * following Filament.
     */
    public function attribute(?string $attribute): self
    {
        $this->attribute = $attribute;

        return $this;
    }

    /**
     * Swaps to the nullable-column mapping: true is whereNotNull, false is
     * whereNull (the documented email_verified_at shape).
     */
    public function nullable(bool $condition = true): self
    {
        $this->nullable = $condition;

        return $this;
    }

    /**
     * Replaces the column mapping wholesale with three request-time closures,
     * each evaluated with the D1 injections (`query`, `data`/`state` carrying
     * ['value' => ?bool]). The blank closure, when given, runs when the filter
     * is unset, matching Filament's composed closure.
     */
    public function queries(Closure $true, Closure $false, ?Closure $blank = null): self
    {
        $this->trueQuery = $true;
        $this->falseQuery = $false;
        $this->blankQuery = $blank;

        return $this;
    }

    public function trueLabel(?string $label): self
    {
        $this->trueLabel = $label;

        return $this;
    }

    public function falseLabel(?string $label): self
    {
        $this->falseLabel = $label;

        return $this;
    }

    public function placeholder(?string $placeholder): self
    {
        $this->placeholder = $placeholder;

        return $this;
    }

    public function column(): string
    {
        return $this->attribute ?? $this->name;
    }

    public function getTrueLabel(): string
    {
        return $this->trueLabel ?? $this->chrome('tables.boolean_true');
    }

    public function getFalseLabel(): string
    {
        return $this->falseLabel ?? $this->chrome('tables.boolean_false');
    }

    /** v5's "{indicator}: {true or false label}" (`TernaryFilter.php:25-41`). */
    protected function defaultIndicators(mixed $applied, array $state): array
    {
        return match ($applied) {
            '1' => [$this->prefixedIndicator($state, $this->getTrueLabel())],
            '0' => [$this->prefixedIndicator($state, $this->getFalseLabel())],
            default => [],
        };
    }

    protected function parseTypedState(array $raw): mixed
    {
        $value = $raw['value'] ?? null;

        // '0' is a real value: compared strictly, never through empty() or
        // truthiness, which would swallow it (the PHP falsy-'0' pitfall,
        // ADR-0030 D2).
        return $value === '1' || $value === '0' ? $value : null;
    }

    protected function typedWireValue(mixed $applied): array
    {
        return is_string($applied) && $applied !== '' ? ['value' => $applied] : [];
    }

    public function defaultValue(): mixed
    {
        return match ($this->default) {
            true => '1',
            false => '0',
            default => null,
        };
    }

    public function apply(Builder $query, mixed $value): Builder
    {
        if ($this->trueQuery !== null && $this->falseQuery !== null) {
            return $this->applyCustomQueries($query, $value);
        }

        if ($value !== '1' && $value !== '0') {
            return $query;
        }

        $truthy = $value === '1';

        if ($this->nullable) {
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

    public function appliesWhenAbsent(): bool
    {
        return $this->blankQuery !== null;
    }

    public function supportsInMemory(): bool
    {
        return $this->trueQuery === null;
    }

    public function matchesRecord(array $record, mixed $value): bool
    {
        if ($value !== '1' && $value !== '0') {
            return true;
        }

        $truthy = $value === '1';
        $cell = $record[$this->column()] ?? null;

        if ($this->nullable) {
            return $truthy ? $cell !== null : $cell === null;
        }

        return (bool) $cell === $truthy;
    }

    public function toArray(): array
    {
        // The labels are node-owned translatable defaults (ADR-0014): the
        // boolean keys are reused from the icon column, and the placeholder is
        // the new ternary key. They resolve here, at serialization, so the
        // renderer keeps English only as tolerance fallbacks.
        $wire = [
            'name' => $this->name,
            'label' => $this->resolvedLabel(),
            'type' => 'ternary',
            'trueLabel' => $this->getTrueLabel(),
            'falseLabel' => $this->getFalseLabel(),
            'placeholder' => $this->placeholder ?? $this->chrome('tables.ternary_placeholder'),
        ];

        return $this->withDefaultMarker($wire);
    }
}
