<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use Closure;
use InvalidArgumentException;

/**
 * RAW attribute bags on the table's own elements (see docs/security-audit.md): v5's extraAttributes()
 * on the table's root, and two Oriel extensions on the toolbar row and the pagination bar, where v5
 * has none. Each resolves once per table, so a closure cannot read a record.
 */
trait HasChromeAttributes
{
    /** @param  array<string, mixed>|Closure  $attributes */
    public function extraAttributes(array|Closure $attributes, bool $merge = false): static
    {
        return $this->pushExtraAttributes('table', $attributes, $merge);
    }

    /** @param  array<string, mixed>|Closure  $attributes */
    public function extraToolbarAttributes(array|Closure $attributes, bool $merge = false): static
    {
        return $this->pushExtraAttributes('toolbar', $attributes, $merge);
    }

    /** @param  array<string, mixed>|Closure  $attributes */
    public function extraPaginationAttributes(array|Closure $attributes, bool $merge = false): static
    {
        return $this->pushExtraAttributes('pagination', $attributes, $merge);
    }

    /** @return array<string, object> */
    private function chromeAttributeProps(): array
    {
        if ($this->hasExtraAttributeSlot('pagination') && ! $this->isPaginated()) {
            throw new InvalidArgumentException(sprintf('The table "%s" calls extraPaginationAttributes() and paginated(false): an unpaginated table draws no pagination bar, so the bag would reach nothing.', $this->id));
        }

        $props = [];

        foreach (['table' => 'extraAttributes', 'toolbar' => 'extraToolbarAttributes', 'pagination' => 'extraPaginationAttributes'] as $slot => $prop) {
            if (! $this->hasExtraAttributeSlot($slot)) {
                continue;
            }

            $this->refuseRecordReadingBag($slot, $slot);

            $attributes = $this->resolvedExtraAttributes($slot);

            if ($attributes !== []) {
                $props[$prop] = (object) $attributes;
            }
        }

        return $props;
    }
}
