<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Oriel\Oriel\Schema\Columns\Column;
use Oriel\Oriel\Schema\Columns\Summarizers\Summarizer;
use Oriel\Oriel\Schema\Components\Table\Group;
use Oriel\Oriel\Schema\Support\AggregateExpression;

/**
 * The table's footer summaries (ADR-0034 S1-S4).
 *
 * THE INVARIANT (S1), which is the whole point of the feature living here rather
 * than on the column: every summary derives from the SAME query the rows derive
 * from. On the query() path that is literally filteredQuery() (ADR-0022 D2), the
 * one applier shared with rendering and with select-all-matching resolution, so
 * a search or a filter narrows the footer by construction. There is no second
 * code path that could fall out of step, because there is no second path.
 *
 * On the records() path the invariant holds for the same structural reason and
 * lands somewhere different: ADR-0011 D2 keeps a static source request-blind, so
 * the ROWS are unfiltered, and therefore the summaries must be too. Summarizing
 * a records() table through the in-memory matchers would have made the footer
 * disagree with the rows it sits under, which is exactly what the invariant
 * exists to forbid. A records() table is also always a single page, so only the
 * total row is ever emitted there.
 */
trait HasSummaries
{
    /** The one alias every per-group read keys by (ADR-0097 D3). */
    private const string GROUP_KEY_ALIAS = 'oriel_group_key';

    private bool|Closure $pageSummary = true;

    private bool|Closure $allSummary = true;

    /**
     * Which summary rows a summarized table emits (ADR-0034 S1), mirroring
     * Filament v5's Table::summaries(). Both default on; the page row is
     * additionally suppressed on a single page, where it would duplicate the
     * total exactly.
     */
    public function summaries(bool|Closure $page = true, bool|Closure $all = true): static
    {
        $this->pageSummary = $page;
        $this->allSummary = $all;

        return $this;
    }

    /** Whether any declared column carries a summarizer. Gates the whole region. */
    private function hasSummarizedColumn(): bool
    {
        foreach ($this->flatColumns as $column) {
            if ($column->hasSummarizers()) {
                return true;
            }
        }

        return false;
    }

    /**
     * The query() path (ADR-0034 S1/S2a). The total row aggregates the filtered
     * query; the page row aggregates that same query windowed to the current
     * page, which is why both are wrapped as a subquery rather than aggregated
     * directly: an aggregate applied to a builder that already carries a limit
     * would aggregate the whole set and then return one row, silently reporting
     * the total where the page was asked for.
     *
     * @param  Builder<covariant Model>  $sortedQuery  filtered and sorted, unpaginated
     * @return list<array{heading: string, values: array<string, mixed>}>
     */
    private function querySummaryRows(Builder $sortedQuery, int $page, int $perPage, bool $hasPages): array
    {
        $rows = [];

        // The page row is emitted first, above the total, so the footer reads
        // narrow-to-wide the way v5's does.
        if ($hasPages && (bool) $this->evaluate($this->pageSummary)) {
            $rows[] = [
                'heading' => $this->chrome('tables.summary_page'),
                'values' => $this->queryValues((clone $sortedQuery)->forPage($page, $perPage)),
            ];
        }

        if ((bool) $this->evaluate($this->allSummary)) {
            $rows[] = [
                'heading' => $this->chrome('tables.summary_total'),
                'values' => $this->queryValues(clone $sortedQuery),
            ];
        }

        return $rows;
    }

    /**
     * One combined aggregate select for every combinable summarizer across every
     * column (ADR-0034 S2a), plus one extra round-trip per non-combinable
     * using() summarizer. That is the cost S3b accepted in exchange for the
     * escape hatch.
     *
     * @param  Builder<covariant Model>  $query
     * @return array<string, mixed>
     */
    private function queryValues(Builder $query): array
    {
        [$plan, $selects] = $this->summaryPlan($query);

        $aggregated = [];

        if ($selects !== []) {
            // newQuery() off the same base builder keeps the connection, grammar,
            // and processor without reaching for the DB facade or a connection
            // name, which is what makes this work on a non-default connection.
            //
            // AggregateExpression rather than selectRaw(): see that class for what
            // is trusted in the composed SQL and why. Every fragment is already a
            // guarded expression object by this point.
            $result = $query->getQuery()
                ->newQuery()
                ->fromSub($query->toBase(), 'oriel_summary')
                ->select($selects)
                ->first();

            $aggregated = $result === null ? [] : (array) $result;
        }

        return $this->summaryValues($plan, $aggregated, static fn (Summarizer $summarizer, Column $column): mixed => $summarizer->summarizeQuery(clone $query, $column->key));
    }

    /**
     * Every combinable summarizer's aliased expressions, in a stable order, so a
     * select and the read-back afterwards cannot drift apart. Shared by the
     * footer rows and the per-group rows (ADR-0097 D3), which is what makes a
     * group's summary the same aggregates as the footer's, over fewer rows.
     *
     * @param  Builder<covariant Model>  $query
     * @return array{0: array<int, list<array{summarizer: Summarizer, aliases: list<string>}>>, 1: list<AggregateExpression>}
     */
    private function summaryPlan(Builder $query): array
    {
        $grammar = $query->getQuery()->getGrammar();
        $plan = [];
        $selects = [];

        foreach ($this->summarizedColumns() as $columnIndex => [$column, $summarizers]) {
            foreach ($summarizers as $summarizerIndex => $summarizer) {
                $aliases = [];

                foreach ($summarizer->aggregates() as $expressionIndex => $expression) {
                    $alias = sprintf('oriel_s%d_%d_%d', $columnIndex, $summarizerIndex, $expressionIndex);
                    $aliases[] = $alias;
                    $selects[] = AggregateExpression::make($grammar, $expression, $column->key, $alias);
                }

                $plan[$columnIndex][] = ['summarizer' => $summarizer, 'aliases' => $aliases];
            }
        }

        return [$plan, $selects];
    }

    /**
     * The plan read back against one row of aggregates. A summarizer with no
     * aliases is a using() one, answered by $runUsing.
     *
     * @param  array<int, list<array{summarizer: Summarizer, aliases: list<string>}>>  $plan
     * @param  array<string, mixed>  $aggregated
     * @param  Closure(Summarizer, Column): mixed  $runUsing
     * @return array<string, mixed>
     */
    private function summaryValues(array $plan, array $aggregated, Closure $runUsing): array
    {
        $values = [];

        foreach ($this->summarizedColumns() as $columnIndex => [$column]) {
            $cells = [];

            foreach ($plan[$columnIndex] ?? [] as $entry) {
                $summarizer = $entry['summarizer'];

                $raw = $entry['aliases'] === []
                    ? $runUsing($summarizer, $column)
                    : $summarizer->reduce(array_map(
                        static fn (string $alias): mixed => $aggregated[$alias] ?? null,
                        $entry['aliases'],
                    ));

                $formatted = $summarizer->format($raw);

                if ($formatted !== null) {
                    $cells[] = ['label' => $summarizer->getLabel(), 'value' => $formatted];
                }
            }

            $cell = $this->summaryCell($cells);

            if ($cell !== null) {
                $values[$column->key] = $cell;
            }
        }

        return $values;
    }

    /**
     * Per-group summary rows (ADR-0097 D3), attached to the page's group
     * descriptors as `summary`.
     *
     * ONE EXTRA QUERY, whatever the number of groups: the footer's own plan run
     * once more over the filtered, unpaginated query with a GROUP BY on the
     * group's key, which is v5's `groupQuery()` shape. A group's total covers
     * the whole group across every page, so it cannot be derived from the rows
     * this page fetched.
     *
     * Two things cost more, and only when they occur. A using() summarizer runs
     * once per group on the page, scoped to that group, which is v5's cost for
     * a non-combinable summarizer and what the 2026-09-23 checkpoint elected.
     * And where several stored values share one key (NULL and '' are both the
     * blank group; a boolean's false and NULL are too), that group's aggregates
     * are re-read in one scoped query rather than merged by hand, which would
     * be wrong for an average.
     *
     * The trailing group is left without a row when it continues onto the next
     * page, v5's rule: its total appears where it ends.
     *
     * ponytail: the grouped query aggregates EVERY group in the filtered set, as
     * v5's does, not only the page's; restrict it with a whereIn over the page's
     * raw keys if a table with very many groups ever measures slow.
     *
     * @param  list<array<string, mixed>>  $descriptors
     * @param  Builder<covariant Model>  $summaryQuery  filtered and sorted, unpaginated
     * @param  array{group: Group, direction: 'asc'|'desc'}  $grouping
     * @return list<array<string, mixed>>
     */
    private function queryGroupSummaries(array $descriptors, Builder $summaryQuery, array $grouping, bool $lastEndsHere): array
    {
        $group = $grouping['group'];
        $keyed = $this->groupKeyedQuery($summaryQuery, $group);
        [$plan, $selects] = $this->summaryPlan($keyed);
        $rows = $keyed->getQuery()
            ->newQuery()
            ->fromSub($keyed->toBase(), 'oriel_group_summary')
            ->select([self::GROUP_KEY_ALIAS, ...$selects])
            ->groupBy(self::GROUP_KEY_ALIAS)
            ->get();

        $byKey = [];

        foreach ($rows as $row) {
            $row = (array) $row;
            $byKey[$this->groupKeyFromStored($group, $row[self::GROUP_KEY_ALIAS] ?? null, $keyed->getModel())][] = $row;
        }

        $last = count($descriptors) - 1;

        foreach ($descriptors as $index => $descriptor) {
            $matches = $byKey[is_string($descriptor['key'] ?? null) ? $descriptor['key'] : ''] ?? [];

            if ($matches === [] || ($index === $last && ! $lastEndsHere)) {
                continue;
            }

            $stored = array_column($matches, self::GROUP_KEY_ALIAS);

            $aggregated = count($matches) === 1 || $selects === []
                ? $matches[0]
                : (array) ($this->scopedGroupBase($keyed, $stored)->select($selects)->first() ?? []);

            $values = $this->summaryValues(
                $plan,
                $aggregated,
                fn (Summarizer $summarizer, Column $column): mixed => $summarizer->summarizeQuery($this->scopedGroupQuery($keyed, $stored), $column->key),
            );

            if ($values !== []) {
                $descriptors[$index]['summary'] = $this->groupSummaryRow($descriptor, $values);
            }
        }

        return $descriptors;
    }

    /**
     * The records() twin: each group's summary over every record holding its
     * key. A static source is one page, so no group continues and every
     * descriptor gets its row. An author key closure works here, because the
     * keys are read in PHP.
     *
     * @param  list<array<string, mixed>>  $descriptors
     * @param  list<array<string, mixed>>  $records
     * @param  array{group: Group, direction: 'asc'|'desc'}  $grouping
     * @return list<array<string, mixed>>
     */
    private function recordGroupSummaries(array $descriptors, array $records, array $grouping): array
    {
        $group = $grouping['group'];

        foreach ($descriptors as $index => $descriptor) {
            $members = new Collection(array_values(array_filter(
                $records,
                static fn (array $record): bool => $group->resolveKey($record) === $descriptor['key'],
            )));

            $values = [];

            foreach ($this->summarizedColumns() as [$column, $summarizers]) {
                $cells = [];

                foreach ($summarizers as $summarizer) {
                    $formatted = $summarizer->format($summarizer->summarizeRecords($members, $column->key));

                    if ($formatted !== null) {
                        $cells[] = ['label' => $summarizer->getLabel(), 'value' => $formatted];
                    }
                }

                $cell = $this->summaryCell($cells);

                if ($cell !== null) {
                    $values[$column->key] = $cell;
                }
            }

            if ($values !== []) {
                $descriptors[$index]['summary'] = $this->groupSummaryRow($descriptor, $values);
            }
        }

        return $descriptors;
    }

    /**
     * @param  array<string, mixed>  $descriptor
     * @param  array<string, mixed>  $values
     * @return array{heading: string, values: array<string, mixed>}
     */
    private function groupSummaryRow(array $descriptor, array $values): array
    {
        $title = is_string($descriptor['title'] ?? null) ? $descriptor['title'] : '';

        return ['heading' => $this->chrome('tables.summary_group', ['group' => $title]), 'values' => $values];
    }

    /**
     * The summary query with the group's key selected beside every column, under
     * one alias, so the grouped read and each scoped one agree on what a key is.
     * A relation path selects the correlated scalar its ordering already uses
     * (ADR-0055 D1), so no outer join can change the row set; date() selects the
     * day.
     *
     * @param  Builder<covariant Model>  $summaryQuery
     * @return Builder<covariant Model>
     */
    private function groupKeyedQuery(Builder $summaryQuery, Group $group): Builder
    {
        $keyed = (clone $summaryQuery)->reorder();
        $column = $group->getColumn();

        // addSelect() keeps the row's own columns only for a subquery; a plain
        // expression would otherwise become the whole select list.
        if ($keyed->getQuery()->columns === null) {
            $keyed->select($keyed->getModel()->qualifyColumn('*'));
        }
        $path = $this->relationPathFor($column, forOrder: true);

        if ($path !== null) {
            return $keyed->addSelect([self::GROUP_KEY_ALIAS => $path->orderSubquery($keyed)]);
        }

        $qualified = $keyed->getModel()->qualifyColumn(str_replace('.', '->', $column));

        if ($group->isDate()) {
            $grammar = $keyed->getQuery()->getGrammar();

            return $keyed->addSelect(AggregateExpression::scalar($grammar, 'date(%s)', $keyed->getModel()->qualifyColumn($column), self::GROUP_KEY_ALIAS));
        }

        return $keyed->addSelect($qualified.' as '.self::GROUP_KEY_ALIAS);
    }

    /**
     * A stored key as the record path would key it. A plain column is read back
     * through the model, so a boolean, enum or date cast keys exactly as the
     * row's own attribute does; a relation path's value is the related column's.
     */
    private function groupKeyFromStored(Group $group, mixed $stored, Model $model): string
    {
        $column = $group->getColumn();

        if (str_contains($column, '.')) {
            return $group->keyFromValue($stored);
        }

        return $group->keyFromValue($model->newInstance()->setRawAttributes([$column => $stored])->getAttribute($column));
    }

    /**
     * The keyed query narrowed to the stored values one group key collects.
     *
     * @param  Builder<covariant Model>  $keyed
     * @param  list<mixed>  $stored
     */
    private function scopedGroupBase(Builder $keyed, array $stored): QueryBuilder
    {
        return self::whereGroupKey($keyed->getQuery()->newQuery()->fromSub($keyed->toBase(), 'oriel_group_summary'), $stored);
    }

    /**
     * The same narrowing as an Eloquent builder over the model's own table name,
     * which is the contract a using() closure is written against. Without the
     * model's global scopes, which the subquery has already applied (or, under a
     * trashed filter, deliberately removed).
     *
     * @param  Builder<covariant Model>  $keyed
     * @param  list<mixed>  $stored
     * @return Builder<covariant Model>
     */
    private function scopedGroupQuery(Builder $keyed, array $stored): Builder
    {
        $scoped = $keyed->getModel()->newQueryWithoutScopes()->fromSub($keyed->toBase(), $keyed->getModel()->getTable());

        self::whereGroupKey($scoped->getQuery(), $stored);

        return $scoped;
    }

    /**
     * @param  list<mixed>  $stored
     */
    private static function whereGroupKey(QueryBuilder $query, array $stored): QueryBuilder
    {
        $present = array_values(array_filter($stored, static fn (mixed $value): bool => $value !== null));

        return $query->where(static function (QueryBuilder $where) use ($stored, $present): void {
            if ($present !== []) {
                $where->whereIn(self::GROUP_KEY_ALIAS, $present);
            }

            if (count($present) !== count($stored)) {
                $where->orWhereNull(self::GROUP_KEY_ALIAS);
            }
        });
    }

    /**
     * The records() path (ADR-0034 S2b). One row only: a static source is a
     * single page, so a page summary would duplicate the total.
     *
     * @param  list<array<string, mixed>>  $records
     * @return list<array{heading: string, values: array<string, mixed>}>
     */
    private function recordSummaryRows(array $records): array
    {
        if (! (bool) $this->evaluate($this->allSummary)) {
            return [];
        }

        $collection = new Collection($records);
        $values = [];

        foreach ($this->summarizedColumns() as [$column, $summarizers]) {
            $cells = [];

            foreach ($summarizers as $summarizer) {
                $formatted = $summarizer->format($summarizer->summarizeRecords($collection, $column->key));

                if ($formatted !== null) {
                    $cells[] = ['label' => $summarizer->getLabel(), 'value' => $formatted];
                }
            }

            $cell = $this->summaryCell($cells);

            if ($cell !== null) {
                $values[$column->key] = $cell;
            }
        }

        return $values === [] ? [] : [[
            'heading' => $this->chrome('tables.summary_total'),
            'values' => $values,
        ]];
    }

    /**
     * The ADR-0024 scalar-default rule applied to a summary cell (ADR-0034 S4a):
     * exactly one summarizer carrying no label emits a bare string, and anything
     * richer emits the list of {label, value} objects the renderer stacks.
     *
     * @param  list<array{label: string|null, value: string}>  $cells
     * @return string|list<array{label?: string, value: string}>|null
     */
    private function summaryCell(array $cells): string|array|null
    {
        if ($cells === []) {
            return null;
        }

        if (count($cells) === 1 && $cells[0]['label'] === null) {
            return $cells[0]['value'];
        }

        return array_map(
            static fn (array $cell): array => $cell['label'] === null
                ? ['value' => $cell['value']]
                : ['label' => $cell['label'], 'value' => $cell['value']],
            $cells,
        );
    }

    /**
     * The summarized columns, keyed by their position in the declared column list
     * so a select alias is stable and collision-free.
     *
     * @return array<int, array{0: Column, 1: list<Summarizer>}>
     */
    private function summarizedColumns(): array
    {
        $summarized = [];

        foreach ($this->flatColumns as $index => $column) {
            if ($column->hasSummarizers()) {
                $summarized[$index] = [$column, $column->summarizers()];
            }
        }

        return $summarized;
    }
}
