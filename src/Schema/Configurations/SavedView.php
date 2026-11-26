<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Configurations;

use InvalidArgumentException;

/**
 * A table's saved view: a named, stored, re-selectable table state.
 *
 * The parameters are the table's logical query-string state, the keys after `tableState()` strips
 * any `queryStringIdentifier()` namespace. The client's `paramName()` writer adds the namespace
 * back, so a view keeps working when a table's identifier changes and the same stored row fits a
 * namespaced table and one that is not.
 *
 * Three families are excluded from a capture. `page`, because page 2 of a changed result set is
 * meaningless and applying a view resets to the first page like any state change. `reordering`, a
 * transient mode rather than a view of the data. And `view`, because a view storing a view nests
 * without end.
 *
 * The column payload rides as its own key, not in the parameters, so column visibility and order
 * still never enter the URL or collide with the data-state parameters; a view may carry a copy of
 * them.
 */
final class SavedView extends BaseSavedConfiguration
{
    /**
     * The logical parameter families a capture may store; `page`, `reordering` and `view` are
     * excluded (see the class docblock). The list is exhaustive against every `$state[...]` read
     * in the table and its concerns.
     *
     * @var list<string>
     */
    public const array CAPTURED_PARAMETERS = ['sort', 'group', 'search', 'column_search', 'filter', 'per_page', 'tab'];

    /** @var array<string, mixed> */
    private array $parameters = [];

    /** @var list<string> */
    private array $columnOrder = [];

    /** @var list<string> */
    private array $hiddenColumns = [];

    private bool $carriesColumns = false;

    private bool $shortcut = false;

    /**
     * The stored table state, as the application read it back. The shape is what
     * `captureSavedView()` produced, so an application that stores what the boundary handed it and
     * hands it back unchanged never needs to know what is inside.
     *
     * The guard is on shape, not meaning. A key outside the captured families is author or storage
     * error and refuses at construction. A well-shaped key naming something that no longer exists
     * is drift, the reader's problem, answered at apply time rather than refused.
     *
     * @param  array<string, mixed>  $parameters
     */
    public function parameters(array $parameters): static
    {
        foreach (array_keys($parameters) as $key) {
            // The strict in_array also catches a non-string key, which a JSON decode of the
            // application's storage can produce.
            if (! in_array($key, self::CAPTURED_PARAMETERS, true)) {
                throw new InvalidArgumentException(sprintf(
                    'A saved view stores only the table state families %s. "%s" is not one of them.',
                    implode(', ', self::CAPTURED_PARAMETERS),
                    $key,
                ));
            }
        }

        $this->parameters = $parameters;

        return $this;
    }

    /** @return array<string, mixed> */
    public function storedParameters(): array
    {
        return $this->parameters;
    }

    /**
     * The view's column state, opt-in per view: a shared view carrying one reader's chrome would
     * rearrange a colleague's columns unless that is what the view is for. A view that never calls
     * this leaves the reader's own localStorage alone.
     *
     * Two empty lists are a declaration, not a no-op: the view wants the declared column layout,
     * which is how a view resets a reader's customisation. `carriesColumns` separates that from
     * absence.
     *
     * @param  array<string>  $order
     * @param  array<string>  $hidden
     */
    public function columns(array $order, array $hidden = []): static
    {
        foreach ([...$order, ...$hidden] as $key) {
            if ($key === '') {
                throw new InvalidArgumentException('A saved view\'s column state is a list of column keys, so every entry must be a non-empty string.');
            }
        }

        $this->columnOrder = array_values($order);
        $this->hiddenColumns = array_values($hidden);
        $this->carriesColumns = true;

        return $this;
    }

    public function carriesColumns(): bool
    {
        return $this->carriesColumns;
    }

    /**
     * Draws the view as a link in the bar of shortcuts above the table's content, beside the
     * picker.
     */
    public function shortcut(bool $condition = true): static
    {
        $this->shortcut = $condition;

        return $this;
    }

    public function isShortcut(): bool
    {
        return $this->shortcut;
    }

    /**
     * The shortcut flag and the column half are the only payload that reaches the client; the
     * parameters stay server side (see the base class).
     *
     * @return array<string, mixed>
     */
    #[\Override]
    protected function payload(): array
    {
        $shortcut = $this->shortcut ? ['shortcut' => true] : [];

        if (! $this->carriesColumns) {
            return $shortcut;
        }

        $columns = [];

        if ($this->columnOrder !== []) {
            $columns['order'] = $this->columnOrder;
        }

        if ($this->hiddenColumns !== []) {
            $columns['hidden'] = $this->hiddenColumns;
        }

        // A view declaring the plain layout carries an empty object rather than nothing, because
        // absence and reset-to-declared are different instructions.
        return [...$shortcut, 'columns' => $columns];
    }
}
