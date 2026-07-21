<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Closure;
use Oriel\Oriel\Schema\Components\Fields\Concerns\NormalizesOptions;

/**
 * A multi-choice checkbox list (ADR-0027 D6). The wire value is an array of the
 * selected option values. Options serialize through the shared normaliser, and
 * columns() lays them out in a responsive grid. It renders on the existing
 * checkbox primitive, so it vendors nothing new. searchable() and
 * bulkToggleable() are deferred (ADR-0027 D6).
 */
final class CheckboxList extends Field
{
    use NormalizesOptions;

    /**
     * The initially selected values, an array of option values. An empty
     * selection is the natural initial value, so an empty array is omitted per
     * ADR-0002 canonical form (the renderer seeds the empty array).
     *
     * @param  array<array-key, mixed>|Closure  $default
     */
    public function default(array|Closure $default): static
    {
        return $this->propUnlessResolved('default', $default, []);
    }

    /**
     * ADR-0029 fill: only a list fits a multi-select value; an associative
     * array or scalar is ignored.
     */
    protected function fillDefault(mixed $value): void
    {
        if (is_array($value) && array_is_list($value)) {
            $this->default($value);
        }
    }

    /**
     * The number of grid columns the options lay out in (Filament's columns()).
     * Omitted at its single-column default per ADR-0002 canonical form.
     */
    public function columns(int|Closure $columns): static
    {
        return $this->propUnlessResolved('columns', $columns, 1);
    }

    protected function type(): string
    {
        return 'checkbox-list';
    }

    /**
     * @return array<string, mixed>
     */
    protected function resolveProps(): array
    {
        return $this->withNormalizedOptions(parent::resolveProps());
    }
}
