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
 * The column manager's own chrome (ADR-0082), beside the manager ADR-0025 built.
 *
 * ONE MEMBER OF v5's SIX IS REFUSED RATHER THAN BUILT, and it is refused on a
 * decision this project has already taken twice. `persistColumnsInSession()`
 * needs a server session write on every toggle, and that mechanism is what
 * ADR-0069 D5 refused BY NAME as "the automatic write on every state change",
 * with `SavedView::default()` shipped in its place and ADR-0025 D4 having
 * already chosen localStorage over a session copy for this exact preference.
 * There is no session store here to toggle, so the setter would be a flag over
 * nothing.
 */
trait HasColumnManager
{
    /**
     * Whether the manager STAGES its changes behind an Apply control.
     *
     * TRUE BY DEFAULT, WHICH IS A BREAKING CHANGE, taken deliberately at the
     * 2026-09-17 checkpoint with v5's shape as the tiebreaker. v5's own
     * `$hasDeferredColumnManager` defaults to true
     * (`Table/Concerns/HasColumnManager.php:35`, v5.8.2) and its manager draws
     * an Apply button; Oriel's applied every toggle on the click. Every table
     * that draws a column manager therefore changes behaviour, and
     * `deferColumnManager(false)` is the one-call migration back.
     *
     * The staged shape is not new machinery: it is the deferred-filters shape
     * ADR-0030 already ships, one surface over.
     */
    private bool|Closure $deferColumnManager = true;

    private ColumnManagerLayout|Closure $columnManagerLayout = ColumnManagerLayout::Dropdown;

    /**
     * Where the reset control sits. Unset means HEADER, v5's, since the ADR-0082
     * amendment of 2026-09-23 (BREAKING): one position for both reset controls
     * a table can carry. `columnManagerResetActionPosition(Footer)` moves it
     * back beneath the toggles. The modal layout refuses it, because v5's modal
     * puts the reset in its footer after Apply whatever this says.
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

    /**
     * Draw the manager as a modal rather than the dropdown it has always been
     * (ADR-0082), v5's `columnManagerLayout()`. The body is the same list of
     * toggles either way; only the surface it sits on changes, which is why
     * this is presentation rather than a second manager.
     */
    public function columnManagerLayout(ColumnManagerLayout|Closure $layout): static
    {
        $this->columnManagerLayout = $layout;

        return $this;
    }

    /** Where the reset control sits, v5's `columnManagerResetActionPosition()`. */
    public function columnManagerResetActionPosition(ColumnManagerResetPosition|Closure|null $position): static
    {
        $this->columnManagerResetPosition = $position;

        return $this;
    }

    /**
     * How many columns the manager's own list is laid out in, over the shared
     * ADR-0028 grid vocabulary so one integer or a breakpoint map both work.
     *
     * Meaningful in the MODAL layout alone, and refused in the dropdown, which
     * is not a narrowing of v5 but a reading of it: v5's dropdown panel is a
     * fixed narrow popover and its own docs introduce this beside the modal. A
     * multi-column grid inside a popover the width of a trigger is the picker
     * ADR-0063 had to shed once already.
     *
     * @param  int|array<string, int>|Closure  $columns
     */
    public function columnManagerColumns(int|array|Closure $columns): static
    {
        // The shared ADR-0028 normaliser, which admits one integer or a
        // breakpoint map and refuses anything outside 1 to 12 with the author's
        // own value in the message.
        $this->columnManagerColumns = $columns instanceof Closure
            ? $columns
            : GridVocabulary::normalizeColumns($columns);

        return $this;
    }

    /**
     * Replace the manager trigger's label or icon (ADR-0082), the ADR-0041
     * footer-customiser pattern as `reorderRecordsTriggerAction()` ports it.
     * The closure is handed the resolved defaults and returns them modified.
     */
    public function columnManagerTriggerAction(?Closure $callback): static
    {
        $this->modifyColumnManagerTriggerUsing = $callback;

        return $this;
    }

    /**
     * The resolved trigger chrome: the localized label and the default icon
     * name with the author's closure applied on top.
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
     * The manager's wire block, emitted only on a table that draws one. Every
     * key but `deferred` is omitted at its default; `deferred` is emitted at
     * its OPT-OUT instead, because true is the default here and canonical form
     * carries the departure rather than the norm.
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
