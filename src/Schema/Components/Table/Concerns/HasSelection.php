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
 * Row selection: v5 keeps these setters in HasBulkActions; here they have their own concern. The
 * renderer still infers the checkbox column from a bulk-action node, so `selectable` travels only
 * when selection is enabled and no bulk action implies it.
 */
trait HasSelection
{
    /**
     * Null infers from the bulk actions; a bool overrides either way, as v5's isSelectionEnabled()
     * does.
     */
    private bool|Closure|null $isSelectable = null;

    private ?Closure $checkIfRecordIsSelectableUsing = null;

    private bool|Closure $selectsCurrentPageOnly = false;

    private bool|Closure $selectsGroupsOnly = false;

    private int|Closure|null $maxSelectableRecords = null;

    /**
     * v5's maxSelectableRecords(), which bounds select-all-matching too. Enforced on the server as
     * well as the client, as v5 does: a browser-only cap is not a cap.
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
     * Checkboxes without a bulk action, so a toolbar Action with accessSelectedRecords() has a
     * selection; v5 spells it the same.
     */
    public function selectable(bool|Closure|null $condition = true): static
    {
        $this->isSelectable = $condition;

        return $this;
    }

    /**
     * A row it refuses has no checkbox, and the same predicate gates a select-all resolution on
     * the server.
     */
    public function checkIfRecordIsSelectableUsing(?Closure $callback): static
    {
        $this->checkIfRecordIsSelectableUsing = $callback;

        return $this;
    }

    /**
     * Removes the "Select all :total" offer. v5 implies it for any table with no query; here a
     * records() array supports select-all, so only a records() closure implies it, since a closure
     * returns one page and nothing can enumerate the rest of the matching set.
     */
    public function selectCurrentPageOnly(bool|Closure $condition = true): static
    {
        $this->selectsCurrentPageOnly = $condition;

        return $this;
    }

    /**
     * v5's selectGroupsOnly(): removes the page checkbox and the "Select all :total" offer; row
     * and group checkboxes stay. A view flag only, as in v5, whose docs promise more than its code
     * enforces.
     */
    public function selectGroupsOnly(bool|Closure $condition = true): static
    {
        $this->selectsGroupsOnly = $condition;

        return $this;
    }

    /** An explicit selectable() wins; otherwise a visible bulk action enables it. */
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
     * Selectable without a predicate. The record injects as `record`, and a typed parameter (`fn
     * (User $user)`) resolves too; a records() row arrives as an array.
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
        return $this->dataSource !== null || (bool) $this->evaluate($this->selectsCurrentPageOnly);
    }

    private function selectsGroupsOnly(): bool
    {
        return (bool) $this->evaluate($this->selectsGroupsOnly);
    }

    /**
     * v5's default: a group checkbox covers the whole group unless selectCurrentPageOnly(). A
     * records() source is one page.
     */
    private function selectsGroupsAcrossPages(): bool
    {
        return $this->records === null
            && $this->hasGroups()
            && $this->isSelectionEnabled()
            && ! $this->selectsCurrentPageOnly();
    }

    /**
     * Every selectable key each group holds across the filtered set, which the checkbox writes
     * into the existing selection (explicit list or except-list), as v5 does, so the envelope
     * needs no third mode. Keys come from the shared grouped read and are resolved in PHP as the
     * page's rows are, so SQL and rows cannot disagree (v5's `where(column, key)` misses a blank
     * group stored as ''.)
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
     * `selectable(false)` beside a bulk action is refused: the action could never fire. Checked at
     * serialization, since either call may come first.
     */
    private function assertSelectionSupportsBulkActions(): void
    {
        if ($this->isSelectionEnabled() || ! $this->hasBulkAction()) {
            return;
        }

        throw new InvalidArgumentException('A table with a bulk action cannot also declare selectable(false): the bulk action would never be reachable, because it is revealed by a selection the reader cannot make.');
    }

    /**
     * Only what the client cannot infer.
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

        // Only with selection enabled, as the number: the client needs it to refuse a click and
        // say why.
        $cap = $this->isSelectionEnabled() ? $this->getMaxSelectableRecords() : null;

        if ($cap !== null) {
            $props['maxSelectableRecords'] = $cap;
        }

        return $props;
    }
}
