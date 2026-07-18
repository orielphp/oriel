<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Closure;
use Oriel\Oriel\Schema\Components\Fields\Concerns\NormalizesOptions;
use Oriel\Oriel\Schema\Concerns\HasPlaceholder;

/**
 * A single-choice select field (ADR-0006). Options serialize as an ordered
 * array of {value, label} objects so option order and value types survive
 * the wire, and the initial selection reuses the shared `default` prop.
 */
final class Select extends Field
{
    use HasPlaceholder;
    use NormalizesOptions;

    /**
     * The initial selection. It matches one option's value; an unset default
     * (this method never called) means no initial selection, so the
     * placeholder shows.
     */
    public function default(string|int|float|Closure $default): static
    {
        return $this->prop('default', $default);
    }

    protected function type(): string
    {
        return 'select';
    }

    /**
     * @return array<string, mixed>
     */
    protected function resolveProps(): array
    {
        return $this->withNormalizedOptions(parent::resolveProps());
    }
}
