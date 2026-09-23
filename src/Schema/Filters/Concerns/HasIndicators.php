<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Filters\Concerns;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Filters\Indicator;

/**
 * A filter's active chips (ADR-0097 D2), following Filament v5's
 * `Filters\Concerns\HasIndicators`: `indicator()` renames the chip's prefix or
 * replaces the chip outright, and `indicateUsing()` replaces the type's own
 * default with the author's closure, evaluated with v5's `data` and `state`
 * over the APPLIED state (the field-keyed form the URL carries).
 *
 * The closure may return one indicator, a list, or a map: a string key sets that
 * indicator's `removeField()`, and a bare string becomes `Indicator::make()`,
 * both v5's own rules (`HasIndicators.php:33-61` at v5.8.4).
 *
 * ONE DIVERGENCE: a `removeField()` naming no field of the filter is REFUSED.
 * v5 silently clears the whole filter instead (`Concerns/HasFilters.php:96-107`),
 * so a typo there removes more than the chip said it would.
 */
trait HasIndicators
{
    private string|Indicator|Closure|null $indicator = null;

    private ?Closure $indicateUsing = null;

    /** The chip's prefix, or a whole Indicator used as the chip as it stands. */
    public function indicator(string|Indicator|Closure|null $indicator): static
    {
        $this->indicator = $indicator;

        return $this;
    }

    public function indicateUsing(?Closure $callback): static
    {
        $this->indicateUsing = $callback;

        return $this;
    }

    /**
     * The chips for an applied value, in order.
     *
     * @return list<Indicator>
     */
    final public function indicators(mixed $applied): array
    {
        $state = $this->indicatorState($applied);

        $raw = $this->indicateUsing === null
            ? $this->defaultIndicators($applied, $state)
            : $this->evaluate($this->indicateUsing, ['data' => $state, 'state' => $state, 'filter' => $this]);

        if ($raw === null || $raw === [] || $raw === '') {
            return [];
        }

        $fields = $this->indicatorFieldNames($applied);
        $indicators = [];

        foreach (is_array($raw) ? $raw : [$raw] as $field => $indicator) {
            if (is_string($indicator)) {
                $indicator = Indicator::make($indicator);
            }

            if (! $indicator instanceof Indicator) {
                throw new InvalidArgumentException(sprintf('The filter "%s" indicates with %s; an indicator is a string or an Indicator.', $this->name, get_debug_type($indicator)));
            }

            if (is_string($field)) {
                $indicator->removeField($field);
            }

            $remove = $indicator->getRemoveField();

            if ($remove !== null && ! in_array($remove, $fields, true)) {
                throw new InvalidArgumentException(sprintf('An indicator on the filter "%s" removes the field "%s", which the filter does not have. Its fields are [%s].', $this->name, $remove, implode(', ', $fields)));
            }

            $indicators[] = $indicator;
        }

        return $indicators;
    }

    /**
     * v5's state for the closures: the applied value in its field-keyed form.
     *
     * @return array<string, mixed>
     */
    protected function indicatorState(mixed $applied): array
    {
        return $this->wireValue($applied);
    }

    /**
     * The type's own chips when the author wrote none. None by default, which
     * is v5's for a filter carrying its own schema: it has no option vocabulary
     * to name a value with, so it asks the author for `indicateUsing()`.
     *
     * @param  array<string, mixed>  $state
     * @return array<array-key, Indicator>
     */
    protected function defaultIndicators(mixed $applied, array $state): array
    {
        return [];
    }

    /**
     * What `removeField()` may name: the fields a schema filter's state is
     * keyed by (a compound field, never its children), or the typed field this
     * filter's value rides under.
     *
     * @return list<string>
     */
    protected function indicatorFieldNames(mixed $applied): array
    {
        return $this->hasSchema() ? $this->stateFieldNames() : array_map('strval', array_keys($this->wireValue($applied)));
    }

    /**
     * "{indicator}: {value}", v5's default chip text, unless the author handed
     * `indicator()` a whole Indicator, which is then the chip as it stands.
     *
     * @param  array<string, mixed>  $state
     */
    protected function prefixedIndicator(array $state, string $value): Indicator
    {
        $indicator = $this->resolvedIndicator($state);

        return $indicator instanceof Indicator ? $indicator : Indicator::make("{$indicator}: {$value}");
    }

    /**
     * @param  array<string, mixed>  $state
     */
    protected function resolvedIndicator(array $state): string|Indicator
    {
        $indicator = $this->evaluate($this->indicator, ['data' => $state, 'state' => $state, 'filter' => $this]);

        return $indicator instanceof Indicator || (is_string($indicator) && $indicator !== '') ? $indicator : $this->resolvedLabel();
    }
}
