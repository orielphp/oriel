<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use LogicException;
use Oriel\Oriel\Schema\Configurations\ColumnManagerTrigger;
use Oriel\Oriel\Schema\Enums\ColumnManagerLayout;
use Oriel\Oriel\Schema\Enums\ColumnManagerResetPosition;
use Oriel\Oriel\Schema\Support\GridVocabulary;

/**
 * The column manager's chrome and where its state is kept: the reader's localStorage, or the
 * host's own storage through persistColumnsUsing(). There is no persistColumnsInSession(): the
 * host's closures keep it wherever the host likes, a session included.
 */
trait HasColumnManager
{
    /**
     * True by default, as in v5: changes are staged behind Apply, the deferred-filters shape.
     * `deferColumnManager(false)` applies each toggle on click.
     */
    private bool|Closure $deferColumnManager = true;

    private ColumnManagerLayout|Closure $columnManagerLayout = ColumnManagerLayout::Dropdown;

    /**
     * Unset means Header, as in v5; Footer puts it beneath the toggles. Refused in the modal
     * layout, where it is always in the footer after Apply.
     */
    private ColumnManagerResetPosition|Closure|null $columnManagerResetPosition = null;

    /** @var int|array<string, int>|Closure */
    private int|array|Closure $columnManagerColumns = 1;

    private ?Closure $modifyColumnManagerTriggerUsing = null;

    private ?Closure $loadColumnsUsing = null;

    private ?Closure $saveColumnsUsing = null;

    private ?string $columnPersistenceUrl = null;

    private ?string $columnPreferenceOwner = null;

    public function deferColumnManager(bool|Closure $condition = true): static
    {
        $this->deferColumnManager = $condition;

        return $this;
    }

    /** The same toggles on a modal instead of the dropdown. */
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
     * The shared grid vocabulary. Modal layout only: refused in the dropdown, a narrow popover.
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
     * Keeps the reader's column visibility and order in the host's storage instead of the
     * browser's. `$load` answers the stored `['order' => [...], 'hidden' => [...]]`, or null for
     * the declared layout; `$save` receives `$columns` in that shape after every change. Both
     * receive `$viewer` and `$request`. The renderer posts to the columns endpoint Page::route()
     * registers.
     */
    public function persistColumnsUsing(Closure $load, Closure $save): static
    {
        $this->loadColumnsUsing = $load;
        $this->saveColumnsUsing = $save;

        return $this;
    }

    public function persistsColumns(): bool
    {
        return $this->saveColumnsUsing !== null;
    }

    /**
     * @internal The class that declares this table, the first to name it: a relation manager's
     * getTable() before the page that draws it, as v5 keys a column choice on the component class.
     */
    public function columnPreferenceOwner(string $class): static
    {
        $this->columnPreferenceOwner ??= $class;

        return $this;
    }

    /** @internal The page names its columns endpoint for this table as it serves it. */
    public function columnPersistenceUrl(string $url): static
    {
        $this->columnPersistenceUrl = $url;

        return $this;
    }

    /**
     * The columns endpoint's write: the posted state bounded as a saved view's is, so an unknown
     * key or a column the reader cannot toggle never reaches the host.
     */
    public function saveColumnState(Request $request): void
    {
        if ($this->saveColumnsUsing === null) {
            throw new LogicException(sprintf('The table "%s" declares no persistColumnsUsing(), so it has no column state to save.', $this->id));
        }

        $columns = $request->input('columns');

        $this->evaluate($this->saveColumnsUsing, [
            'columns' => $this->boundColumnState(is_array($columns) ? $columns : []),
            'viewer' => $request->user(),
            'request' => $request,
        ]);
    }

    /**
     * The persistence the manager is drawn with: the endpoint and the stored state, read through
     * the same bound as a save.
     *
     * @return array<string, mixed>
     */
    private function columnPersistenceProps(): array
    {
        if ($this->loadColumnsUsing === null) {
            return [];
        }

        if ($this->columnPersistenceUrl === null) {
            throw new LogicException(sprintf('The table "%s" calls persistColumnsUsing(), and no page endpoint serves it: register its page with Page::route(), or its resource with Resource::routes(), whose list page gets the columns endpoint. A relation manager\'s table and a resource\'s create, edit and view pages have none, so a table there keeps the reader\'s browser storage: drop persistColumnsUsing() from it.', $this->id));
        }

        $request = request();
        $stored = $this->evaluate($this->loadColumnsUsing, ['viewer' => $request->user(), 'request' => $request]);

        if ($stored !== null && ! is_array($stored)) {
            throw new InvalidArgumentException(sprintf('The persistColumnsUsing() load closure of the table "%s" must return an array of order and hidden column keys, or null; it returned %s.', $this->id, get_debug_type($stored)));
        }

        $persist = ['url' => $this->columnPersistenceUrl];

        // A stored order that splits a group predates the group, so it gives way to the declared
        // layout rather than failing the page.
        try {
            if ($stored !== null) {
                $persist['state'] = $this->boundColumnState($stored);
            }
        } catch (ValidationException) {
        }

        return ['persist' => $persist];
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
     * Only on a table with a manager. Every key is omitted at its default except `key` and
     * `deferred`, which travels at its opt-out. `key` names the reader's stored choice: a short hash
     * of the declaring class and the table's id, shared by every record the table is drawn for (v5
     * keys it on the component class alone, `HasColumnManager::getTableColumnsSessionKey()`).
     *
     * @return array<string, mixed>
     */
    private function columnManagerProps(): array
    {
        $props = ['key' => substr(md5($this->columnPreferenceOwner.'|'.$this->id), 0, 12)];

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

        return [...$props, ...$this->columnPersistenceProps()];
    }
}
