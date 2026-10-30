<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Oriel\Oriel\Schema\Support\GridVocabulary;

/**
 * The grid of a Tab or a Step, v5's: one column unless the child names its own with columns()
 * or the Tabs or Wizard holding it names one for every child. The child's own declaration wins
 * even when it is the default, so `columns(1)` stays one column inside a container that says
 * two.
 */
trait InheritsColumns
{
    use HasColumns;

    private bool $declaresColumns = false;

    /** @var int|non-empty-array<string, int>|null */
    private int|array|null $inheritedColumns = null;

    /**
     * @param  int|array<string, int|null>  $columns
     */
    public function columns(int|array $columns = 2): static
    {
        $this->declaresColumns = true;

        return $this->propUnless('columns', GridVocabulary::normalizeColumns($columns), $this->columnsWireDefault());
    }

    /**
     * Set by the Tabs or Wizard holding this child as it serializes, so what the container says
     * reaches the child unless the child said otherwise.
     *
     * @internal
     *
     * @param  int|non-empty-array<string, int>|null  $columns
     */
    public function inheritColumns(int|array|null $columns): static
    {
        $this->inheritedColumns = $columns;

        return $this;
    }

    /**
     * @param  array<string, mixed>  $props
     * @return array<string, mixed>
     */
    protected function withInheritedColumns(array $props): array
    {
        if ($this->declaresColumns || $this->inheritedColumns === null || $this->inheritedColumns === $this->columnsWireDefault()) {
            return $props;
        }

        return [...$props, 'columns' => $this->inheritedColumns];
    }

    protected function columnsWireDefault(): int
    {
        return 1;
    }
}
