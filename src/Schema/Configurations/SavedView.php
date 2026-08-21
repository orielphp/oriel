<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Configurations;

use InvalidArgumentException;

/**
 * A table's saved view (ADR-0069 D1): a named, stored, re-selectable table
 * state, and the first and so far only subclass of the shared named
 * configuration base.
 *
 * WHAT IT STORES, and what it deliberately does not. The parameters are the
 * table's own LOGICAL query-string state, meaning the keys as they appear after
 * `tableState()` has stripped any `queryStringIdentifier()` namespace. That is
 * what makes a view portable: the namespace is added back by the client's single
 * `paramName()` writer, so a view keeps working when a table's identifier
 * changes, and the same stored row is correct for a table that is namespaced and
 * one that is not. `tableState()` strips on read and `paramName()` adds on write;
 * a view stores exactly what sits between them.
 *
 * Three families are excluded from a capture, each for its own reason. `page`,
 * because a view pointing at page 2 of a result set that has since changed is
 * meaningless, and applying a view resets to the first page the way every other
 * state change does. `reordering`, because it is a transient mode rather than a
 * view of the data. And `view` itself, because a view storing a view nests
 * without end.
 *
 * The COLUMN payload is the D3 unification, and it rides as its own key rather
 * than being folded into the parameters. That is what keeps ADR-0025 D4 intact
 * word for word: column visibility and order still never enter the URL, they
 * still never collide with the data-state parameters, and they are still a
 * personal chrome preference. What changes is only that a view may now carry a
 * copy of them, which is the opt-in server side ADR-0025 D4's own divergence note
 * left open. The consumer settles that this belongs together: the consumer stores its
 * `params` and its `columns` in ONE row, and its server-side column persistence
 * route writes that same row with no name on it.
 */
final class SavedView extends BaseSavedConfiguration
{
    /**
     * The logical parameter families a capture may store. `page`, `reordering`
     * and `view` are absent by the reasoning in the class docblock, and the list
     * is exhaustive against what `tableState()` is read for, verified by
     * enumerating every `$state[...]` read in the table and its concerns.
     *
     * @var list<string>
     */
    public const array CAPTURED_PARAMETERS = ['sort', 'group', 'search', 'column_search', 'filter', 'per_page'];

    /** @var array<string, mixed> */
    private array $parameters = [];

    /** @var list<string> */
    private array $columnOrder = [];

    /** @var list<string> */
    private array $hiddenColumns = [];

    private bool $carriesColumns = false;

    /**
     * The stored table state, as the application read it back out of its own
     * storage. The shape is the one `captureSavedView()` produced when the view
     * was saved, so an application that stores what the boundary handed it and
     * hands it back unchanged never has to know what is inside.
     *
     * The guard is on the SHAPE rather than on the meaning, and the division is
     * deliberate. A key outside the captured families is author or storage error
     * and refuses here, loudly, at construction. A key that is well-shaped but
     * names something that no longer EXISTS is drift, which is the reader's
     * problem rather than the author's, and it is answered at apply time by the
     * D2 contract instead of being refused.
     *
     * @param  array<string, mixed>  $parameters
     */
    public function parameters(array $parameters): static
    {
        foreach (array_keys($parameters) as $key) {
            // The strict in_array also catches a non-string key, which a JSON
            // decode of an application's own storage can produce.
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
     * The view's column state (D3), opt-in per view.
     *
     * Opt-in rather than always captured because a SHARED view carrying one
     * reader's chrome is wrong: applying a colleague's view should not silently
     * rearrange your own columns unless that is what the view is for. A view that
     * never calls this carries no column state and leaves the reader's own
     * localStorage alone.
     *
     * Calling it with two empty lists is still a declaration rather than a
     * no-op, and the distinction is load bearing: it means "this view wants the
     * DECLARED column layout", which is how a view resets a reader's
     * customisation. `carriesColumns` is what separates that from absence.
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
     * The column half is the only payload that reaches the client. The
     * parameters stay server side by construction (see the base class).
     *
     * @return array<string, mixed>
     */
    protected function payload(): array
    {
        if (! $this->carriesColumns) {
            return [];
        }

        $columns = [];

        if ($this->columnOrder !== []) {
            $columns['order'] = $this->columnOrder;
        }

        if ($this->hiddenColumns !== []) {
            $columns['hidden'] = $this->hiddenColumns;
        }

        // A view that declares the plain declared layout carries an empty object
        // rather than nothing, because absence and "reset to declared" are
        // different instructions to the client.
        return ['columns' => $columns];
    }
}
