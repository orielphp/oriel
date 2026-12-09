<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Columns\Concerns;

use InvalidArgumentException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\BulkAction;

/**
 * Content under a column in the table's one footer row: any schema component a table region may
 * hold. Oriel only (v5 has the table's contentFooter() and per-column summarizers, no column
 * footer). Content, not an aggregate: it never follows search, filters, sort, pagination or
 * grouping, which is why it is not a summarizer option. It rides the serialized column as
 * `footer`, because a Column is not a Component and has no slots; the table's walks reach it
 * through footerComponents().
 */
trait HasFooter
{
    /** @var list<Component> */
    private array $footer = [];

    /** @param  array<Component>  $components */
    public function footer(array $components): static
    {
        foreach ($components as $component) {
            if ($component instanceof BulkAction || ($component instanceof ActionGroup && $component->containsBulkAction())) {
                throw new InvalidArgumentException(sprintf('A bulk action cannot go in the footer of the column "%s": it is REVEALED by a selection, and a footer is always drawn. Put it in toolbarActions().', $this->key));
            }
        }

        $this->footer = array_values($components);

        return $this;
    }

    /** @return list<Component> */
    public function footerComponents(): array
    {
        return $this->footer;
    }

    public function hasFooter(): bool
    {
        return $this->footer !== [];
    }

    /** @return list<array<string, mixed>> */
    private function footerNodes(): array
    {
        return array_values(array_map(
            static fn (Component $component): array => $component->toNode(),
            array_filter($this->footer, static fn (Component $component): bool => $component->isVisible()),
        ));
    }
}
