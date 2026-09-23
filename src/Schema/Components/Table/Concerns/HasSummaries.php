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
    /** The aliases every per-group read keys by (ADR-0097 D3). */
    private const string GROUP_KEY_ALIAS = 'oriel_group_key';

    private const string GROUP_RAW_ALIAS = 'oriel_group_raw';

    private const string GROUP_SAMPLE_ALIAS = 'oriel_group_sample';

    private const string GROUP_COUNT_ALIAS = 'oriel_group_count';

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
     * @param  array{keyed: QueryBuilder, byKey: array<string, list<array<string, mixed>>>, samples: array<string, Model>, plan: array<int, list<array{summarizer: Summarizer, aliases: list<string>}>>, selects: list<AggregateExpression>}  $keyedGroups
     * @return list<array<string, mixed>>
     */
    private function queryGroupSummaries(array $descriptors, Builder $summaryQuery, array $grouping, bool $lastEndsHere, array $keyedGroups): array
    {
        $model = $summaryQuery->getModel();
        ['keyed' => $keyed, 'byKey' => $byKey, 'plan' => $plan, 'selects' => $selects] = $keyedGroups;

        foreach ($descriptors as $index => $descriptor) {
            $key = is_string($descriptor['key'] ?? null) ? $descriptor['key'] : '';
            $matches = $byKey[$key] ?? [];

            if ($matches === [] || ! $this->endsGroupHere($descriptors, $index, $lastEndsHere)) {
                continue;
            }

            $stored = array_column($matches, self::GROUP_KEY_ALIAS);

            $aggregated = count($matches) === 1 || $selects === []
                ? $matches[0]
                : (array) ($this->scopedGroupBase($keyed, $stored)->select($selects)->first() ?? []);

            $values = $this->summaryValues(
                $plan,
                $aggregated,
                fn (Summarizer $summarizer, Column $column): mixed => $summarizer->summarizeQuery($this->scopedGroupQuery($keyed, $model, $stored), $column->key),
            );

            if ($values !== []) {
                $descriptors[$index]['summary'] = $this->groupSummaryRow($descriptor, $values);
            }
        }

        return $descriptors;
    }

    /**
     * The one grouped read over the whole filtered set (ADR-0097 D3), shared by
     * every per-group consumer: the summary rows, the across-pages group
     * checkbox (ADR-0098) and groupsOnly(). Each stored value of the group's key
     * arrives with one sample row and its row count, plus the summary plan's
     * aggregates when a column is summarized, ordered the way the rows are.
     *
     * A stored value is keyed by resolving one of its OWN rows exactly as the
     * page's rows are resolved: through the table's query, its casts, its
     * accessors and its relations. Normalising the stored value by hand cannot
     * match a JSON boolean, a related model's cast or an accessor reading a
     * sibling attribute, and each of those broke a total once. `byKey` therefore
     * lists, per resolved key, every stored value that key collects (NULL and ''
     * are both the blank group; a boolean's false and NULL are too), and
     * `samples` holds each key's first sample.
     *
     * @param  Builder<covariant Model>  $summaryQuery  filtered and sorted, unpaginated
     * @param  array{group: Group, direction: 'asc'|'desc'}  $grouping
     * @return array{keyed: QueryBuilder, byKey: array<string, list<array<string, mixed>>>, samples: array<string, Model>, plan: array<int, list<array{summarizer: Summarizer, aliases: list<string>}>>, selects: list<AggregateExpression>}
     */
    private function keyedGroups(Builder $summaryQuery, array $grouping): array
    {
        $group = $grouping['group'];
        $model = $summaryQuery->getModel();
        $grammar = $summaryQuery->getQuery()->getGrammar();
        $keyed = $this->groupKeyedRows($summaryQuery, $group);
        [$plan, $selects] = $this->hasSummarizedColumn() ? $this->summaryPlan($summaryQuery) : [[], []];

        $rows = $keyed->newQuery()
            ->fromSub($keyed, 'oriel_group_summary')
            ->select([
                self::GROUP_KEY_ALIAS,
                AggregateExpression::make($grammar, 'min(%s)', $model->getKeyName(), self::GROUP_SAMPLE_ALIAS),
                AggregateExpression::make($grammar, 'count(%s)', $model->getKeyName(), self::GROUP_COUNT_ALIAS),
                ...$selects,
            ])
            ->groupBy(self::GROUP_KEY_ALIAS)
            ->orderBy(self::GROUP_KEY_ALIAS, $grouping['direction'])
            ->get()
            ->map(static fn (object $row): array => (array) $row)
            ->all();

        $samples = $this->eagerLoadGrouping((clone $summaryQuery)->reorder(), $grouping)
            ->whereKey(array_values(array_filter(array_column($rows, self::GROUP_SAMPLE_ALIAS), static fn (mixed $key): bool => $key !== null)))
            ->get()
            ->keyBy($model->getKeyName());

        $byKey = [];
        $firstSamples = [];

        foreach ($rows as $row) {
            $sample = $samples->get($row[self::GROUP_SAMPLE_ALIAS] ?? null);

            if (! $sample instanceof Model) {
                continue;
            }

            $key = $group->resolveKey($sample);
            $byKey[$key][] = $row;
            $firstSamples[$key] ??= $sample;
        }

        return ['keyed' => $keyed, 'byKey' => $byKey, 'samples' => $firstSamples, 'plan' => $plan, 'selects' => $selects];
    }

    /**
     * Whether a run is where its group's row belongs: the LAST run of its key on
     * the page (a key can recur when the order does not keep a group's stored
     * values together, as NULL and '' can under NULLS LAST), and not the page's
     * trailing run when its group continues onto the next page.
     *
     * @param  list<array<string, mixed>>  $descriptors
     */
    private function endsGroupHere(array $descriptors, int $index, bool $lastEndsHere): bool
    {
        $key = $descriptors[$index]['key'] ?? null;

        for ($later = $index + 1; $later < count($descriptors); $later++) {
            if (($descriptors[$later]['key'] ?? null) === $key) {
                return false;
            }
        }

        return $index !== count($descriptors) - 1 || $lastEndsHere;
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
            if (! $this->endsGroupHere($descriptors, $index, lastEndsHere: true)) {
                continue;
            }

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
     * The summary query's rows with the group's key beside every column, under
     * one alias, read in a DERIVED table so the key is the value the row itself
     * carries: a select alias such as a count, a JSON path, or a column on a
     * prefixed connection all resolve there, where a qualified base-table
     * reference would not. A relation path selects the correlated scalar its
     * ordering already uses (ADR-0055 D1), inside the base query it correlates
     * to; `date()` takes the day of whatever the key reads.
     *
     * @param  Builder<covariant Model>  $summaryQuery
     */
    private function groupKeyedRows(Builder $summaryQuery, Group $group): QueryBuilder
    {
        $base = (clone $summaryQuery)->reorder();
        $column = $group->getColumn();
        $grammar = $base->getQuery()->getGrammar();
        $path = $this->relationPathFor($column, forOrder: true);

        $raw = $path !== null
            ? $base->addSelect([self::GROUP_RAW_ALIAS => $path->orderSubquery($base)])->toBase()
            : $base->getQuery()->newQuery()->fromSub($base->toBase(), 'oriel_group_base')->select(['*', str_replace('.', '->', $column).' as '.self::GROUP_RAW_ALIAS]);

        return $raw->newQuery()
            ->fromSub($raw, 'oriel_group_rows')
            ->select(['*', AggregateExpression::make($grammar, $group->isDate() ? 'date(%s)' : '%s', self::GROUP_RAW_ALIAS, self::GROUP_KEY_ALIAS)]);
    }

    /**
     * The keyed rows narrowed to the stored values one group key collects.
     *
     * @param  list<mixed>  $stored
     */
    private function scopedGroupBase(QueryBuilder $keyed, array $stored, string $alias = 'oriel_group_summary'): QueryBuilder
    {
        return self::whereGroupKey($keyed->newQuery()->fromSub($keyed, $alias), $stored);
    }

    /**
     * The same narrowing as an Eloquent builder over the model's own table name,
     * which is the contract a using() closure is written against. Without the
     * model's global scopes, which the rows have already applied (or, under a
     * trashed filter, deliberately removed).
     *
     * @param  list<mixed>  $stored
     * @return Builder<Model>
     */
    private function scopedGroupQuery(QueryBuilder $keyed, Model $model, array $stored): Builder
    {
        $scoped = $model->newQueryWithoutScopes()->fromSub($keyed, $model->getTable());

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
