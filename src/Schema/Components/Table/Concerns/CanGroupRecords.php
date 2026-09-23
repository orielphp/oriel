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
 * Record grouping (ADR-0058), following Filament v5's `groups()` /
 * `defaultGroup()`.
 *
 * THE ORDERING HALF NEEDED NO NEW MACHINERY, and the roadmap's own filing said
 * otherwise. It claimed ADR-0045's vocabulary served the plain-column case but
 * not v5's relationship-subquery branch; testing rather than inheriting that
 * (the standing research-decays rule) found the second half FALSE. ADR-0055 D1
 * already shipped `RelationPath::orderSubquery()`, Oriel's own equivalent of
 * v5's `RelationshipOrderer::buildSubquery()`, and `applyRelationOrder()`
 * already routes any expression whose primary column is a relation path through
 * it. So a group order is `SortExpression::column()` and nothing more, and the
 * ADR-0045 closed seam is never even approached: grouping is a second consumer
 * of an EXISTING member, not a request for a new one.
 *
 * Oriel's version is stronger than v5's on both sides of that branch. A morph
 * constraint's class string travels as a BINDING here, because the subquery
 * reaches `orderBy()` as a builder and Laravel's `createSub()` lifts its
 * bindings; v5 interpolates through `Connection::escape()`. And a dotted path is
 * resolved through `hasAttribute()`/`isRelation()`, where v5's
 * `Group::getRelationshipName()` is pure string `beforeLast('.')` and
 * `RelationshipOrderer::buildRelationshipChain()` then calls the segment as a
 * method unguarded — so `Group::make('meta.title')` over a JSON column throws
 * there while `groupQuery()` on the same class guards the same question
 * correctly (verified at v5.7.6).
 *
 * THE GROUP OUTRANKS THE READER'S SORT, as v5's does: grouping's clause is
 * applied first, so a clicked column sorts WITHIN each group rather than across
 * the table, which is the only reading under which rows stay contiguous.
 *
 * ONE DIVERGENCE ON TOP OF THAT. When the reader's sort names the group's OWN
 * column, v5 emits two clauses over it and the second can never do anything,
 * leaving the header showing a direction the query does not apply. Here that
 * click steers the GROUP's direction instead: one clause, no dead SQL, and a
 * header that tells the truth.
 */
trait CanGroupRecords
{
    /** @var array<string, Group> */
    private array $groups = [];

    private ?string $defaultGroupId = null;

    private bool|Closure $collapsedGroupsByDefault = false;

    private bool|Closure $groupingSettingsHidden = false;

    private bool|Closure $groupingDirectionSettingHidden = false;

    private bool|Closure $isGroupsOnly = false;

    /**
     * The ways this table may be grouped, offered to the reader in the toolbar.
     *
     *     ->groups([
     *         Group::make('status'),
     *         Group::make('owner.name')->label('Owner')->collapsible(),
     *     ])
     *
     * @param  list<Group>  $groups
     */
    public function groups(array $groups): static
    {
        if ($groups === []) {
            throw new InvalidArgumentException('A table that declares groups() needs at least one group.');
        }

        $keyed = [];

        foreach ($groups as $group) {
            if (array_key_exists($group->getId(), $keyed)) {
                throw new InvalidArgumentException(sprintf('The group id "%s" is declared twice, and an id is what the query string and the collapse state ride, so two groups cannot share one.', $group->getId()));
            }

            $keyed[$group->getId()] = $group;
        }

        $this->groups = $keyed;

        return $this;
    }

    /**
     * The group applied when the request names none.
     *
     * DIVERGENCE, recorded: v5 accepts an id matching no declared group and
     * quietly builds an ad-hoc `Group` for it (`getDefaultGroup()`, v5.7.6), so a
     * typo becomes a silent grouping by a column nobody declared. Here it is
     * refused by name, because the selector could never offer such a group and a
     * reader would have no way back to it once they picked another.
     */
    public function defaultGroup(string|Group $group): static
    {
        $id = $group instanceof Group ? $group->getId() : $group;

        if ($this->groups === []) {
            throw new InvalidArgumentException('defaultGroup() names one of the groups this table declares, so groups() comes first.');
        }

        if (! array_key_exists($id, $this->groups)) {
            throw new InvalidArgumentException(sprintf('defaultGroup("%s") names no declared group. The declared ids are [%s].', $id, implode(', ', array_keys($this->groups))));
        }

        $this->defaultGroupId = $id;

        return $this;
    }

    /** Groups start folded, which is v5's `collapsedGroupsByDefault()`. */
    public function collapsedGroupsByDefault(bool|Closure $condition = true): static
    {
        $this->collapsedGroupsByDefault = $condition;

        return $this;
    }

    /** Hides the toolbar selector, leaving the default group applied and fixed. */
    public function groupingSettingsHidden(bool|Closure $condition = true): static
    {
        $this->groupingSettingsHidden = $condition;

        return $this;
    }

    /** Hides the direction control alone, leaving the group itself selectable. */
    public function groupingDirectionSettingHidden(bool|Closure $condition = true): static
    {
        $this->groupingDirectionSettingHidden = $condition;

        return $this;
    }

    /**
     * Show each group's summary row and hide its records, v5's `groupsOnly()`
     * (ADR-0098): a report of one row per group across the whole filtered set.
     *
     * It takes effect only while a group is active, which is where v5's VIEW
     * gates it (`index.blade.php:105`, `$isGroupsOnly() && $group`) and where its
     * query does not: v5 also switches pagination, sorting and eager loading off
     * on the flag alone (`Table/Concerns/CanPaginateRecords.php:134`,
     * `Concerns/CanSortRecords.php:80`, `Concerns/HasRecords.php:47`, v5.8.4), so
     * a v5 reader who ungroups gets every record unpaginated and unsorted. Here
     * an ungrouped table is an ordinary table.
     *
     * While it is active no record is fetched at all. The groups come from the
     * one grouped query the summaries already run (ADR-0097 D3), where v5 loads
     * every record of the filtered set to find the boundaries. There are no
     * pages, as in v5, no sort, which v5 ignores, and no selection, which v5
     * switches off (`index.blade.php:115`).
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

    /**
     * groupsOnly() replaces the records with the summary rows, so it needs both a
     * group to summarize by and a summarized column: without one of them v5
     * renders a table body with nothing in it.
     */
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
     * groupsOnly()'s descriptors on the query() path (ADR-0098): one per GROUP
     * across the whole filtered set rather than one per run on a page, read off
     * the shared grouped query in the group's own order, titled and described
     * from each group's sample row, each carrying its summary headed by the
     * title alone, which is v5's heading in this mode (`index.blade.php:2120`).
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
     * groupsOnly() on the records() path: the runs a static source already holds,
     * merged so each key is one row however the array interleaves them.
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
     * Every groupsOnly() row, headed by its title and naming each summarized
     * column, empty where nothing came out. A group whose summaries were all
     * empty is still a group, and a row that named no column would lose both
     * its place in the report and its cells' alignment (the ADR-0098 review:
     * the renderer draws a groupsOnly row from its summary, so it dropped them).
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
     * The active group and its direction, or null when the table is ungrouped.
     *
     * REORDERING WINS, which is v5's own one-directional rule
     * (`Concerns\CanGroupRecords::getTableGrouping()` returns null outright while
     * reordering, v5.7.6). Declaring both stays legal, because they take turns
     * rather than conflict: refusing the pair at construction would forbid a
     * table v5 supports and a reader uses coherently.
     *
     * @param  array<string, mixed>  $state  This table's slice of the query string (ADR-0037 T1).
     * @return array{group: Group, direction: 'asc'|'desc'}|null
     */
    private function resolveGrouping(array $state): ?array
    {
        if (! $this->hasGroups() || $this->isReordering($state)) {
            return null;
        }

        $requested = $this->requestedGrouping($state);

        // Read with an explicit branch rather than `??`, because the reader's
        // "ungrouped" IS a null group and `??` cannot tell it from an absent
        // parameter: coalescing here silently restored the default group every
        // time someone turned grouping off on a table that declared one.
        $group = $requested === null
            ? ($this->defaultGroupId === null ? null : $this->groups[$this->defaultGroupId])
            : $requested['group'];

        if ($group === null) {
            return null;
        }

        $direction = $requested['direction'] ?? 'asc';

        // A click on the group's own column steers the GROUP rather than adding a
        // clause behind an identical one. Resolved here so the wire's `group` and
        // the applied SQL cannot disagree.
        $sort = $this->requestedSort($state);

        if ($sort !== null && $sort['column'] === $group->getColumn()) {
            $direction = $sort['direction'];
        }

        return ['group' => $group, 'direction' => $direction];
    }

    /**
     * The reader's own grouping, whitelisted against the declared ids exactly as
     * a sort is whitelisted against sortable() columns (ADR-0011 D3).
     *
     * The dialect is Oriel's own, not v5's (ADR-0058 D4): a leading `-` means
     * descending, which is what `sort` already says. v5 spells the same state
     * `status:desc`; the semantics are identical and one dialect per query string
     * beats two.
     *
     * An explicit empty value is the reader turning grouping OFF, and it has to
     * be distinguishable from an absent parameter, or a table with a
     * defaultGroup() could never be ungrouped. The KEY's presence is the signal,
     * not its value: Laravel's global ConvertEmptyStringsToNull cleans the query
     * bag too (`TransformsRequest::clean()`), so under the default middleware the
     * client's `group=` arrives as a present key holding null, and reading the
     * value alone restored the default group (found by the ADR-0098 demo).
     *
     * @param  array<string, mixed>  $state  This table's slice of the query string (ADR-0037 T1).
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
     * The order with the group's clause in front (D3).
     *
     * Any resolved expression naming the group's own column is dropped, which is
     * the same reasoning `assertOrdersEachColumnOnce()` applies at construction,
     * applied here because the reader supplies one of the two sides.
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
     * Eager-loads the relation a group reads through, so resolving one title per
     * row does not become one query per row. v5 does the same
     * (`Group::applyEagerLoading()`).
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
     * The page's group runs, in order (ADR-0058 D1). One descriptor per
     * CONTIGUOUS run of records sharing a key, carrying the finished title and
     * the run's length, so the client renders a header where it is told to and
     * derives nothing.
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

            // Boundaries ride the KEY, never the rendered title: two neighbours
            // that happen to read alike are two groups, and v5 merges them.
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

        // D2: v5 splits a group at a page boundary and re-emits its header with
        // nothing marking it, so a continued group is indistinguishable from a new
        // one. The run that carries over says so.
        if ($continuesPreviousPage && $descriptors !== []) {
            $descriptors[0]['continued'] = true;
        }

        return $descriptors;
    }

    /**
     * The active grouping's wire state, mirroring `sort`'s shape.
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
     * The selector's options. Omitted entirely when the settings are hidden, so a
     * table with a fixed default group ships no control and no option list.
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
     * A query table refuses a group whose key comes from a closure wherever the
     * group is keyed in SQL: its per-group summaries group there (ADR-0097 D3),
     * and its group checkbox finds the group's rows beyond the page there
     * (ADR-0098). No GROUP BY can reproduce a PHP closure. Checked over every
     * declared group rather than the active one, so the author meets it on the
     * first render instead of a reader meeting it on picking the group. v5 groups
     * by the column and looks the result up by the closure's key, so its rows
     * silently miss, and it scopes a group checkbox with `where(column, key)`.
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

            // An accessor is a closure too, and one reading a sibling attribute
            // makes the stored value a COARSER key than the row's: two rows the
            // row path keys apart share one GROUP BY row (found by the
            // 2026-09-23 review). A cast is a function of the stored value alone,
            // so it stays allowed.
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
