<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Components\Table\Group;
use Oriel\Oriel\Schema\Support\SortExpression;

/**
 * Record grouping, v5's groups()/defaultGroup(). A group order is an ordinary SortExpression;
 * relation paths order through RelationPath::orderSubquery(). Stronger than v5 in two places: a
 * morph class travels as a binding (v5 escapes it into SQL), and a dotted path is resolved as
 * relation or attribute (v5 calls the segment as a method, so a JSON-column group throws). The
 * group outranks the reader's sort, as in v5, so rows stay contiguous. One divergence: sorting by
 * the group's own column steers the group's direction instead of adding a dead second clause.
 */
trait CanGroupRecords
{
    /** @var array<string, Group> */
    private array $groups = [];

    private ?string $defaultGroupId = null;

    /** @var 'asc'|'desc' */
    private string $defaultGroupDirection = 'asc';

    private bool|Closure $collapsedGroupsByDefault = false;

    private bool|Closure $groupingSettingsHidden = false;

    private bool|Closure $groupingDirectionSettingHidden = false;

    private bool|Closure $isGroupsOnly = false;

    /**
     * The groupings offered to the reader in the toolbar. A bare string is v5's shorthand for
     * `Group::make($string)`.
     *
     *     ->groups([
     *         'status',
     *         Group::make('owner.name')->label('Owner')->collapsible(),
     *     ])
     *
     * @param  list<Group|string>  $groups
     */
    public function groups(array $groups): static
    {
        if ($groups === []) {
            throw new InvalidArgumentException('A table that declares groups() needs at least one group.');
        }

        $keyed = [];

        foreach ($groups as $group) {
            $group = $group instanceof Group ? $group : Group::make($group);

            if (array_key_exists($group->getId(), $keyed)) {
                throw new InvalidArgumentException(sprintf('The group id "%s" is declared twice, and an id is what the query string and the collapse state ride, so two groups cannot share one.', $group->getId()));
            }

            $keyed[$group->getId()] = $group;
        }

        $this->groups = $keyed;

        return $this;
    }

    /**
     * The group applied until the reader picks another, and the direction it runs in, v5's pair.
     * An undeclared id is refused, where v5 builds an ad-hoc group for it: the selector could
     * never offer it back. The pair is checked at serialization, so it does not matter whether
     * groups() or defaultGroup() comes first.
     */
    public function defaultGroup(string|Group $group, string $direction = 'asc'): static
    {
        $normalized = strtolower($direction);

        if ($normalized !== 'asc' && $normalized !== 'desc') {
            throw new InvalidArgumentException(sprintf('The default group direction "%s" is not one of asc, desc.', $direction));
        }

        $this->defaultGroupId = $group instanceof Group ? $group->getId() : $group;
        $this->defaultGroupDirection = $normalized;

        return $this;
    }

    private function assertDefaultGroupIsDeclared(): void
    {
        if ($this->defaultGroupId === null) {
            return;
        }

        if ($this->groups === []) {
            throw new InvalidArgumentException(sprintf('defaultGroup("%s") names one of the groups this table declares, and the table declares none. Declare it with groups().', $this->defaultGroupId));
        }

        if (! array_key_exists($this->defaultGroupId, $this->groups)) {
            throw new InvalidArgumentException(sprintf('defaultGroup("%s") names no declared group. The declared ids are [%s].', $this->defaultGroupId, implode(', ', array_keys($this->groups))));
        }
    }

    public function collapsedGroupsByDefault(bool|Closure $condition = true): static
    {
        $this->collapsedGroupsByDefault = $condition;

        return $this;
    }

    /** Leaves the default group applied and fixed. */
    public function groupingSettingsHidden(bool|Closure $condition = true): static
    {
        $this->groupingSettingsHidden = $condition;

        return $this;
    }

    public function groupingDirectionSettingHidden(bool|Closure $condition = true): static
    {
        $this->groupingDirectionSettingHidden = $condition;

        return $this;
    }

    /**
     * v5's groupsOnly(): one summary row per group across the filtered set, only while a group is
     * active (v5 also drops pagination and sorting when ungrouped). No record is fetched: the
     * groups come from the summaries' grouped query, where v5 loads every record. No pages, sort
     * or selection, as in v5.
     */
    public function groupsOnly(bool|Closure $condition = true): static
    {
        $this->isGroupsOnly = $condition;

        return $this;
    }

    private function isGroupsOnly(): bool
    {
        return (bool) $this->evaluate($this->isGroupsOnly);
    }

    /** Needs a group and a summarized column, or v5 renders an empty body. */
    private function assertGroupsOnlyRendersSomething(): void
    {
        if (! $this->isGroupsOnly()) {
            return;
        }

        if (! $this->hasGroups()) {
            throw new InvalidArgumentException('groupsOnly() shows each group\'s summary row in place of its records, and this table declares no groups(), so there is nothing for it to show. Declare the groups, or drop the flag.');
        }

        if (! $this->hasSummarizedColumn()) {
            throw new InvalidArgumentException('groupsOnly() shows each group\'s summary row in place of its records, and no column here is summarized, so a grouped table would render an empty body. Summarize a column, or drop the flag.');
        }
    }

    /**
     * One per group across the filtered set, from the shared grouped query in group order, each
     * summary headed by the title alone (v5's heading in this mode).
     *
     * @param  Builder<covariant Model>  $query  filtered, unpaginated
     * @param  array{group: Group, direction: 'asc'|'desc'}  $grouping
     * @return list<array<string, mixed>>
     */
    private function groupsOnlyDescriptors(Builder $query, array $grouping): array
    {
        $group = $grouping['group'];
        $keyedGroups = $this->keyedGroups($query, $grouping);
        $blankTitle = $this->chrome('tables.group_blank');
        $descriptors = [];

        foreach ($keyedGroups['byKey'] as $key => $rows) {
            $key = (string) $key;
            $sample = $keyedGroups['samples'][$key];
            $title = $group->resolveTitle($sample, $key, $blankTitle);
            $count = 0;

            foreach ($rows as $row) {
                $stored = $row[self::GROUP_COUNT_ALIAS] ?? 0;
                $count += is_numeric($stored) ? (int) $stored : 0;
            }

            $descriptor = ['key' => $key, 'title' => $title, 'count' => $count];
            $description = $group->resolveDescription($sample, $title);

            if ($description !== null) {
                $descriptor['description'] = $description;
            }

            $descriptors[] = $descriptor;
        }

        return $this->headedByTitle($this->queryGroupSummaries($descriptors, $query, $grouping, lastEndsHere: true, keyedGroups: $keyedGroups));
    }

    /**
     * The runs a static source holds, merged so each key is one row.
     *
     * @param  list<array<string, mixed>>  $records
     * @param  array{group: Group, direction: 'asc'|'desc'}  $grouping
     * @return list<array<string, mixed>>
     */
    private function recordGroupsOnlyDescriptors(array $records, array $grouping): array
    {
        $merged = [];

        foreach ($this->groupDescriptors($records, $grouping, continuesPreviousPage: false) as $descriptor) {
            $key = $descriptor['key'];

            if (array_key_exists($key, $merged)) {
                $merged[$key]['count'] += $descriptor['count'];

                continue;
            }

            $merged[$key] = $descriptor;
        }

        return $this->headedByTitle($this->recordGroupSummaries(array_values($merged), $records, $grouping));
    }

    /**
     * Every row names each summarized column, empty where nothing came out, so a group with empty
     * summaries keeps its row and its alignment.
     *
     * @param  list<array<string, mixed>>  $descriptors
     * @return list<array<string, mixed>>
     */
    private function headedByTitle(array $descriptors): array
    {
        $keys = array_map(static fn (array $summarized): string => $summarized[0]->key, $this->summarizedColumns());

        return array_map(
            static function (array $descriptor) use ($keys): array {
                $summary = is_array($descriptor['summary'] ?? null) ? $descriptor['summary'] : [];
                $values = is_array($summary['values'] ?? null) ? $summary['values'] : [];
                $named = [];

                foreach ($keys as $key) {
                    $named[$key] = $values[$key] ?? [];
                }

                return [...$descriptor, 'summary' => ['heading' => $descriptor['title'] ?? '', 'values' => $named]];
            },
            $descriptors,
        );
    }

    private function hasGroups(): bool
    {
        return $this->groups !== [];
    }

    /**
     * Null while reordering, as v5's getTableGrouping() does; declaring both stays legal.
     *
     * @param  array<string, mixed>  $state  This table's slice of the query string.
     * @return array{group: Group, direction: 'asc'|'desc'}|null
     */
    private function resolveGrouping(array $state): ?array
    {
        $this->assertDefaultGroupIsDeclared();

        if (! $this->hasGroups() || $this->isReordering($state)) {
            return null;
        }

        $requested = $this->requestedGrouping($state);

        // An explicit branch: "ungrouped" is a null group, which `??` cannot tell from an absent
        // parameter.
        $group = $requested === null
            ? ($this->defaultGroupId === null ? null : $this->groups[$this->defaultGroupId])
            : $requested['group'];

        if ($group === null) {
            return null;
        }

        $direction = $requested['direction'] ?? $this->defaultGroupDirection;

        // Resolved here so the wire's `group` and the SQL agree.
        $sort = $this->requestedSort($state);

        if ($sort !== null && $sort['column'] === $group->getColumn()) {
            $direction = $sort['direction'];
        }

        return ['group' => $group, 'direction' => $direction];
    }

    /**
     * Whitelisted against the declared ids, as a sort is. A leading `-` means descending (v5
     * writes `status:desc`), matching `sort`. The key's presence means "ungrouped" even when its
     * value is null: ConvertEmptyStringsToNull turns `group=` into null.
     *
     * @param  array<string, mixed>  $state  This table's slice of the query string.
     * @return array{group: Group|null, direction: 'asc'|'desc'}|null
     */
    private function requestedGrouping(array $state): ?array
    {
        if (! array_key_exists('group', $state)) {
            return null;
        }

        $param = $state['group'];

        if ($param === null || $param === '') {
            return ['group' => null, 'direction' => 'asc'];
        }

        if (! is_string($param)) {
            return null;
        }

        $descending = str_starts_with($param, '-');
        $id = ltrim($param, '-');

        return array_key_exists($id, $this->groups)
            ? ['group' => $this->groups[$id], 'direction' => $descending ? 'desc' : 'asc']
            : null;
    }

    /**
     * The group's clause first; any expression on the group's own column is dropped.
     *
     * @param  array{group: Group, direction: 'asc'|'desc'}|null  $grouping
     * @param  list<SortExpression>  $order
     * @return list<SortExpression>
     */
    private function groupedOrder(?array $grouping, array $order): array
    {
        if ($grouping === null) {
            return $order;
        }

        $column = $grouping['group']->getColumn();

        $expression = SortExpression::column($column);

        if ($grouping['direction'] === 'desc') {
            $expression = $expression->descending();
        }

        return [$expression, ...array_values(array_filter(
            $order,
            static fn (SortExpression $member): bool => $member->primaryColumn() !== $column,
        ))];
    }

    /**
     * So resolving a title per row is not a query per row, as v5 does.
     *
     * @param  Builder<covariant Model>  $query
     * @param  array{group: Group, direction: 'asc'|'desc'}|null  $grouping
     * @return Builder<covariant Model>
     */
    private function eagerLoadGrouping(Builder $query, ?array $grouping): Builder
    {
        if ($grouping === null) {
            return $query;
        }

        $path = $this->relationPathFor($grouping['group']->getColumn(), forOrder: true);

        return $path === null ? $query : $query->with($path->relationName());
    }

    /**
     * One descriptor per contiguous run sharing a key, with its finished title and length; the
     * client derives nothing.
     *
     * @param  list<Model|array<string, mixed>>  $records
     * @param  array{group: Group, direction: 'asc'|'desc'}|null  $grouping
     * @return list<array{key: string, title: string, count: int, description?: string, continued?: true}>
     */
    private function groupDescriptors(array $records, ?array $grouping, bool $continuesPreviousPage): array
    {
        if ($grouping === null) {
            return [];
        }

        $group = $grouping['group'];
        $blankTitle = $this->chrome('tables.group_blank');
        $descriptors = [];

        foreach ($records as $record) {
            $key = $group->resolveKey($record);
            $last = $descriptors === [] ? null : $descriptors[count($descriptors) - 1];

            // Boundaries follow the key, not the title: v5 merges neighbours that read alike.
            if ($last !== null && $last['key'] === $key) {
                $descriptors[count($descriptors) - 1]['count']++;

                continue;
            }

            $title = $group->resolveTitle($record, $key, $blankTitle);
            $descriptor = ['key' => $key, 'title' => $title, 'count' => 1];

            $description = $group->resolveDescription($record, $title);

            if ($description !== null) {
                $descriptor['description'] = $description;
            }

            $descriptors[] = $descriptor;
        }

        // A run that carries over from the previous page says so (v5's is indistinguishable from a
        // new group).
        if ($continuesPreviousPage && $descriptors !== []) {
            $descriptors[0]['continued'] = true;
        }

        return $descriptors;
    }

    /**
     * Shaped like `sort`.
     *
     * @param  array{group: Group, direction: 'asc'|'desc'}|null  $grouping
     * @return array<string, mixed>|null
     */
    private function groupState(?array $grouping): ?array
    {
        if ($grouping === null) {
            return null;
        }

        $state = ['key' => $grouping['group']->getId()];

        if ($grouping['direction'] === 'desc') {
            $state['direction'] = 'desc';
        }

        if ($grouping['group']->isCollapsible()) {
            $state['collapsible'] = true;

            if ((bool) $this->evaluate($this->collapsedGroupsByDefault)) {
                $state['collapsedByDefault'] = true;
            }
        }

        return $state;
    }

    /**
     * Omitted when the settings are hidden.
     *
     * @return list<array{value: string, label: string}>
     */
    private function groupOptions(): array
    {
        if (! $this->hasGroups() || (bool) $this->evaluate($this->groupingSettingsHidden)) {
            return [];
        }

        return array_values(array_map(
            static fn (Group $group): array => ['value' => $group->getId(), 'label' => $group->getLabel()],
            $this->groups,
        ));
    }

    /**
     * A closure-keyed group is refused on a query table: per-group summaries and the group
     * checkbox key groups in SQL, and no GROUP BY reproduces a closure. Checked over every
     * declared group so the author meets it first. v5 silently misses rows here.
     */
    private function assertGroupsSummarizable(): void
    {
        [$because, $instead] = match (true) {
            $this->hasSummarizedColumn() => ['this table summarizes a column: each group\'s summary is grouped in SQL', 'drop the summarizer'],
            $this->selectsGroupsAcrossPages() => ['its group checkbox selects the whole group across every page, which is scoped in SQL', 'keep the checkbox on the page with selectCurrentPageOnly()'],
            default => [null, null],
        };

        if ($because === null) {
            return;
        }

        $model = $this->query?->getModel();

        foreach ($this->groups as $group) {
            if ($group->hasKeyClosure()) {
                throw new InvalidArgumentException(sprintf('The group "%s" derives its key with getKeyFromRecordUsing(), and %s, which cannot run a PHP closure. Group by a column instead, or %s.', $group->getId(), $because, $instead));
            }

            if ($model === null) {
                continue;
            }

            // An accessor is a closure too: one reading a sibling attribute makes the stored value
            // a coarser key. A cast depends on the stored value alone, so it stays allowed.
            $path = $this->relationPathFor($group->getColumn(), forOrder: true);
            [$owner, $attribute] = $path?->finalAttribute() ?? [$model, explode('.', $group->getColumn())[0]];

            if ($owner->hasGetMutator($attribute) || $owner->hasAttributeGetMutator($attribute)) {
                throw new InvalidArgumentException(sprintf('The group "%s" reads "%s" through an accessor on %s, and %s over the stored value, which an accessor can key differently. Group by the stored column, or %s.', $group->getId(), $attribute, $owner::class, $because, $instead));
            }
        }
    }

    private function hidesGroupingDirection(): bool
    {
        return (bool) $this->evaluate($this->groupingDirectionSettingHidden);
    }
}
