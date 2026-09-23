<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Columns\Summarizers\Summarizer;
use Oriel\Oriel\Schema\Components\Table\Group;
use Oriel\Oriel\Schema\Support\AggregateExpression;

/**
 * Row selection as a capability in its own right (ADR-0040).
 *
 * Filament v5 keeps `selectable()`, `checkIfRecordIsSelectableUsing()`, and
 * `selectCurrentPageOnly()` in its `HasBulkActions` table concern. Oriel's
 * equivalent concern is named for the slot it fills (`HasToolbarActions`), so
 * selection lands here instead of swelling it: it is now three setters, a
 * per-record predicate, and its own contribution to the wire and to the
 * ADR-0022 resolution, none of which is about the toolbar.
 *
 * Until ADR-0040 selection existed only as a consequence of declaring a bulk
 * action, and the renderer inferred the checkbox column from the presence of a
 * `bulk-action` node. That inference stays: `selectable` only reaches the wire
 * when selection is enabled and NO bulk action makes it inferable, which is
 * exactly the new case, and which is what keeps every shipped table fixture
 * byte identical.
 */
trait HasSelection
{
    /**
     * Null means "infer from the bulk actions", the ADR-0019 D2 behaviour. An
     * explicit bool overrides the inference in either direction, mirroring
     * v5's `isSelectionEnabled()`, which returns an explicitly set bool before
     * it ever scans the actions.
     */
    private bool|Closure|null $isSelectable = null;

    private ?Closure $checkIfRecordIsSelectableUsing = null;

    private bool|Closure $selectsCurrentPageOnly = false;

    private bool|Closure $selectsGroupsOnly = false;

    private int|Closure|null $maxSelectableRecords = null;

    /**
     * The most records a reader may have selected at once (v5's
     * `maxSelectableRecords()`, ADR-0071's elected member built by that record's
     * amendment). It bounds ADR-0022's `mode: 'all'`, which was unbounded by
     * design until now.
     *
     * v5 ENFORCES IT ON THE SERVER AS WELL AS THE CLIENT, which is the
     * load-bearing finding rather than a detail: its client disables the
     * checkbox (`resources/js/components/table.js:269-289`) and its server
     * throws on the resolved-collection path and applies a `limit()` on the
     * builder path (`Concerns/HasBulkActions.php:263-265` and `:308-310`, plus a
     * third mirror at `:345-347` for the pivot branch, v5.7.6). A cap enforced
     * only in the browser is not a cap.
     */
    public function maxSelectableRecords(int|Closure|null $count): static
    {
        $this->maxSelectableRecords = $count;

        return $this;
    }

    public function getMaxSelectableRecords(): ?int
    {
        $resolved = $this->evaluate($this->maxSelectableRecords);

        return is_int($resolved) ? $resolved : null;
    }

    /**
     * Enable the checkbox column without a bulk action, so a plain toolbar
     * Action carrying accessSelectedRecords() has a selection to dispatch
     * (ADR-0040 S1). v5 spells the same override the same way.
     */
    public function selectable(bool|Closure|null $condition = true): static
    {
        $this->isSelectable = $condition;

        return $this;
    }

    /**
     * A record-aware predicate deciding whether a row may be selected at all
     * (ADR-0040 S2, ADR-0017 closures). A row it refuses renders no checkbox,
     * and it is ALSO applied server side when a mode=all bulk action resolves
     * its set, so the two answers cannot disagree.
     */
    public function checkIfRecordIsSelectableUsing(?Closure $callback): static
    {
        $this->checkIfRecordIsSelectableUsing = $callback;

        return $this;
    }

    /**
     * Suppress the cross-page "Select all :total" offer, so a selection can
     * only ever be the rows the reader can see (ADR-0040 T2).
     *
     * Divergence from v5, recorded: v5's getter reads
     * `evaluate($this->selectsCurrentPageOnly) || (! $this->hasQuery())`, so an
     * array-backed table opts in implicitly. Oriel does not, because ADR-0022
     * D2 deliberately gave the records() path full matchingKeys() support and a
     * hidden rule would contradict it.
     */
    public function selectCurrentPageOnly(bool|Closure $condition = true): static
    {
        $this->selectsCurrentPageOnly = $condition;

        return $this;
    }

    /**
     * Leave the group checkbox as the table's only selection control, v5's
     * `selectGroupsOnly()` (ADR-0098): no row checkbox, no page checkbox and no
     * "Select all :total" offer, so every selection is a union of whole groups.
     *
     * It is a VIEW flag and nothing more, which is v5's own reading measured at
     * v5.8.4: seven readers, every one in `index.blade.php` hiding a control, and
     * none in `table.js` or on the server. v5's docs add that it prevents
     * selecting across several groups at once; nothing in v5 enforces that, and
     * the checkpoint elected the code over the sentence.
     */
    public function selectGroupsOnly(bool|Closure $condition = true): static
    {
        $this->selectsGroupsOnly = $condition;

        return $this;
    }

    /**
     * Whether the table carries a checkbox column at all. An explicit
     * selectable() wins; otherwise a visible bulk action enables it, which is
     * the ADR-0019 D2 rule unchanged.
     */
    public function isSelectionEnabled(): bool
    {
        $explicit = $this->evaluate($this->isSelectable);

        if (is_bool($explicit)) {
            return $explicit;
        }

        return $this->hasBulkAction();
    }

    public function checksIfRecordIsSelectable(): bool
    {
        return $this->checkIfRecordIsSelectableUsing !== null;
    }

    /**
     * Evaluates the predicate for one record, defaulting to selectable when no
     * predicate is declared. The record injects under `record`, and
     * EvaluatesClosures' own type scan resolves a differently named model
     * parameter from the same value, so `fn (User $user)` works too (ADR-0017
     * D4). A records() row arrives as a plain array, exactly as it does for
     * formatStateUsing.
     */
    public function isRecordSelectable(mixed $record): bool
    {
        if ($this->checkIfRecordIsSelectableUsing === null) {
            return true;
        }

        return (bool) $this->evaluate($this->checkIfRecordIsSelectableUsing, ['record' => $record]);
    }

    private function selectsCurrentPageOnly(): bool
    {
        return (bool) $this->evaluate($this->selectsCurrentPageOnly);
    }

    private function selectsGroupsOnly(): bool
    {
        return (bool) $this->evaluate($this->selectsGroupsOnly);
    }

    /**
     * Whether a group checkbox reaches past the page (ADR-0098), v5's default:
     * its `getGroupedSelectableTableRecordKeys()` scopes the filtered query by
     * the group unless `selectsCurrentPageOnly()` (`Concerns/HasBulkActions.php:173-206`,
     * v5.8.4). A records() source is one page, so its group is already whole.
     */
    private function selectsGroupsAcrossPages(): bool
    {
        return $this->records === null
            && $this->hasGroups()
            && $this->isSelectionEnabled()
            && ! $this->selectsCurrentPageOnly();
    }

    /**
     * Each descriptor's group, whole: every selectable row key the group holds
     * across every page of the filtered set, so the checkbox writes them into
     * the ADR-0022 selection it already has (the explicit list, or out of the
     * except-list in all mode). That is v5's own mechanism, and it is why the
     * envelope needed no third mode (ADR-0098 D1).
     *
     * The rows are found through the shared grouped read, which knows every
     * stored value each key collects, and then keyed in PHP exactly as the page's
     * rows are, so a key the SQL scope and the row path would disagree on cannot
     * slip between them. v5 scopes with `where(column, key)` instead
     * (`Grouping/Group.php:395-423`), which reads the blank group as NULL alone.
     *
     * ponytail: every render ships the keys of the groups on its page and hydrates
     * their rows, v5's cost; a third envelope mode naming groups rather than keys
     * is the upgrade if a consumer's groups measure large.
     *
     * @param  list<array<string, mixed>>  $descriptors
     * @param  Builder<covariant Model>  $summaryQuery  filtered and sorted, unpaginated
     * @param  array{group: Group, direction: 'asc'|'desc'}  $grouping
     * @param  array{keyed: QueryBuilder, byKey: array<string, list<array<string, mixed>>>, samples: array<string, Model>, plan: array<int, list<array{summarizer: Summarizer, aliases: list<string>}>>, selects: list<AggregateExpression>}  $keyedGroups
     * @return list<array<string, mixed>>
     */
    private function withGroupSelectionKeys(array $descriptors, Builder $summaryQuery, array $grouping, array $keyedGroups): array
    {
        $group = $grouping['group'];
        $wanted = [];
        $stored = [];

        foreach ($descriptors as $descriptor) {
            $key = is_string($descriptor['key'] ?? null) ? $descriptor['key'] : '';
            $wanted[$key] = [];

            foreach ($keyedGroups['byKey'][$key] ?? [] as $row) {
                $stored[] = $row[self::GROUP_KEY_ALIAS] ?? null;
            }
        }

        if ($stored !== []) {
            $model = $summaryQuery->getModel();

            $members = $this->scopedGroupBase($keyedGroups['keyed'], $stored, 'oriel_group_members')->select($model->getKeyName());

            $query = $this->eagerLoadGrouping((clone $summaryQuery)->reorder(), $grouping)
                ->whereIn($model->getQualifiedKeyName(), $members);

            foreach ($this->lazyByRowKey($query) as $record) {
                $key = $group->resolveKey($record);

                if (array_key_exists($key, $wanted) && $this->isRecordSelectable($record)) {
                    $wanted[$key][] = $this->resolveRowKey($record);
                }
            }
        }

        return array_map(
            static fn (array $descriptor): array => [...$descriptor, 'keys' => $wanted[is_string($descriptor['key'] ?? null) ? $descriptor['key'] : ''] ?? []],
            $descriptors,
        );
    }

    /**
     * selectGroupsOnly() hides every selection control but the group checkbox,
     * so on a table with no groups it would leave nothing to select with.
     */
    private function assertGroupsOnlySelectionHasGroups(): void
    {
        if (! $this->selectsGroupsOnly() || $this->hasGroups()) {
            return;
        }

        throw new InvalidArgumentException('selectGroupsOnly() leaves the group checkbox as the only selection control, and this table declares no groups(), so nothing could ever be selected. Declare the groups, or drop the flag.');
    }

    /**
     * A bulk action that can never be fired is author misuse, so an explicit
     * selectable(false) beside one fails fast rather than rendering a menu
     * behind a selection the reader cannot make. Checked at serialization
     * rather than in the setter, because either call may come first.
     */
    private function assertSelectionSupportsBulkActions(): void
    {
        if ($this->isSelectionEnabled() || ! $this->hasBulkAction()) {
            return;
        }

        throw new InvalidArgumentException('A table with a bulk action cannot also declare selectable(false): the bulk action would never be reachable, because it is revealed by a selection the reader cannot make.');
    }

    /**
     * The selection props, added to the node only when they are not already
     * implied. `selectable` rides the wire exactly when selection is enabled
     * and no bulk action makes it inferable client side.
     *
     * @return array<string, mixed>
     */
    private function selectionProps(): array
    {
        $props = [];

        if ($this->isSelectionEnabled() && ! $this->hasBulkAction()) {
            $props['selectable'] = true;
        }

        if ($this->isSelectionEnabled() && $this->selectsCurrentPageOnly()) {
            $props['selectCurrentPageOnly'] = true;
        }

        if ($this->isSelectionEnabled() && $this->selectsGroupsOnly()) {
            $props['selectGroupsOnly'] = true;
        }

        // The cap (ADR-0071). Gated on selection being enabled, because a cap on
        // a table with no checkboxes bounds nothing, and emitted as the integer
        // rather than as a flag: the client needs the NUMBER to decide which
        // click to refuse and what to say about it.
        $cap = $this->isSelectionEnabled() ? $this->getMaxSelectableRecords() : null;

        if ($cap !== null) {
            $props['maxSelectableRecords'] = $cap;
        }

        return $props;
    }
}
