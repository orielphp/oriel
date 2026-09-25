<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Configurations\ColumnManagerTrigger;
use Oriel\Oriel\Schema\Enums\ColumnManagerLayout;
use Oriel\Oriel\Schema\Enums\ColumnManagerResetPosition;
use Oriel\Oriel\Schema\Support\GridVocabulary;

/**
 * The column manager's chrome. `persistColumnsInSession()` is refused: it needs a session write on
 * every toggle, and visibility is kept in localStorage (a SavedView::default() covers a server
 * default).
 */
trait HasColumnManager
{
    /**
     * True by default, as v5's `$hasDeferredColumnManager`: changes are staged behind Apply, the
     * deferred-filters shape. `deferColumnManager(false)` applies each toggle on click.
     */
    private bool|Closure $deferColumnManager = true;

    private ColumnManagerLayout|Closure $columnManagerLayout = ColumnManagerLayout::Dropdown;

    /**
     * Unset means Header, as in v5; Footer puts it beneath the toggles. Refused in the modal
     * layout, where v5 always puts it in the footer after Apply.
     */
    private ColumnManagerResetPosition|Closure|null $columnManagerResetPosition = null;

    /** @var int|array<string, int>|Closure */
    private int|array|Closure $columnManagerColumns = 1;

    private ?Closure $modifyColumnManagerTriggerUsing = null;

    public function deferColumnManager(bool|Closure $condition = true): static
    {
        $this->deferColumnManager = $condition;

        return $this;
    }

    /** v5's columnManagerLayout(): the same toggles on a modal instead of the dropdown. */
    public function columnManagerLayout(ColumnManagerLayout|Closure $layout): static
    {
        $this->columnManagerLayout = $layout;

        return $this;
    }

    public function columnManagerResetActionPosition(ColumnManagerResetPosition|Closure|null $position): static
    {
        $this->columnManagerResetPosition = $position;

        return $this;
    }

    /**
     * The shared grid vocabulary. Modal layout only: refused in the dropdown, a narrow popover (as
     * v5's docs imply).
     *
     * @param  int|array<string, int>|Closure  $columns
     */
    public function columnManagerColumns(int|array|Closure $columns): static
    {
        // The shared normaliser: one integer or a breakpoint map, 1 to 12.
        $this->columnManagerColumns = $columns instanceof Closure
            ? $columns
            : GridVocabulary::normalizeColumns($columns);

        return $this;
    }

    /**
     * The closure receives the resolved defaults and returns them modified, as
     * reorderRecordsTriggerAction() does.
     */
    public function columnManagerTriggerAction(?Closure $callback): static
    {
        $this->modifyColumnManagerTriggerUsing = $callback;

        return $this;
    }

    /**
     * The localized label and default icon with the author's closure applied.
     *
     * @return array{label: string, icon: string, iconChanged: bool}
     */
    private function columnManagerTrigger(): array
    {
        $defaultIcon = 'sliders-horizontal';
        $default = ColumnManagerTrigger::make($this->chrome('tables.column_manager'), $defaultIcon);

        if ($this->modifyColumnManagerTriggerUsing === null) {
            return ['label' => $default->resolvedLabel(), 'icon' => $defaultIcon, 'iconChanged' => false];
        }

        $resolved = ($this->modifyColumnManagerTriggerUsing)($default);

        if (! $resolved instanceof ColumnManagerTrigger) {
            throw new InvalidArgumentException(sprintf(
                'A columnManagerTriggerAction() closure returns the trigger it was given, modified; it returned %s. The trigger can honour a label() and an icon() and nothing else, so there is nothing else to return.',
                get_debug_type($resolved),
            ));
        }

        $icon = $resolved->resolvedIcon();

        return [
            'label' => $resolved->resolvedLabel(),
            'icon' => $icon,
            'iconChanged' => $icon !== $defaultIcon,
        ];
    }

    /**
     * Only on a table with a manager. Every key is omitted at its default except `deferred`, which
     * travels at its opt-out.
     *
     * @return array<string, mixed>
     */
    private function columnManagerProps(): array
    {
        $props = [];

        if (! (bool) $this->evaluate($this->deferColumnManager)) {
            $props['deferred'] = false;
        }

        $layout = $this->evaluate($this->columnManagerLayout);

        if ($layout instanceof ColumnManagerLayout && $layout !== ColumnManagerLayout::Dropdown) {
            $props['layout'] = $layout->value;
        }

        if ($this->columnManagerResetPosition !== null && ($props['layout'] ?? null) === ColumnManagerLayout::Modal->value) {
            throw new InvalidArgumentException('columnManagerResetActionPosition() has no effect on ColumnManagerLayout::Modal: the modal draws its reset in its own footer, after Apply, which is where Filament puts it too. Drop the call, or keep the dropdown layout.');
        }

        $reset = $this->evaluate($this->columnManagerResetPosition);

        if ($reset instanceof ColumnManagerResetPosition && $reset !== ColumnManagerResetPosition::Header) {
            $props['resetPosition'] = $reset->value;
        }

        $columns = $this->evaluate($this->columnManagerColumns);

        if ($columns !== 1 && (is_int($columns) || is_array($columns))) {
            if (($props['layout'] ?? null) !== ColumnManagerLayout::Modal->value) {
                throw new InvalidArgumentException('columnManagerColumns() lays the manager\'s list out in a grid, which needs the room a modal has: the dropdown panel is a narrow popover. Call columnManagerLayout(ColumnManagerLayout::Modal) as well, or drop the column count.');
            }

            $props['columns'] = $columns;
        }

        $trigger = $this->columnManagerTrigger();

        if ($trigger['iconChanged']) {
            $props['triggerIcon'] = $trigger['icon'];
        }

        return $props;
    }
}
