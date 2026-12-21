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
 * Footer summaries. Every summary derives from the same query the rows do: on the query() path
 * that is searchedAndFilteredQuery(), shared with rendering and select-all, so search and filters
 * narrow the footer by construction (filteredQuery() adds the selection cap and refuses a
 * selectability predicate, neither of which applies to a summary). A records() source is request-blind, so its summaries are unfiltered
 * too, and single-page, so only the total row appears.
 */
trait HasSummaries
{
    private const string GROUP_KEY_ALIAS = 'oriel_group_key';

    private const string GROUP_RAW_ALIAS = 'oriel_group_raw';

    private const string GROUP_SAMPLE_ALIAS = 'oriel_group_sample';

    private const string GROUP_COUNT_ALIAS = 'oriel_group_count';

    private bool|Closure $pageSummary = true;

    private bool|Closure $allSummary = true;

    /**
     * v5's summaries(), under v5's parameter names. Both on by default; the page row is dropped on
     * a single page, where it equals the total.
     */
    public function summaries(bool|Closure $pageCondition = true, bool|Closure $allTableCondition = true): static
    {
        $this->pageSummary = $pageCondition;
        $this->allSummary = $allTableCondition;

        return $this;
    }

    private function hasSummarizedColumn(): bool
    {
        return array_any($this->flatColumns, static fn (Column $column): bool => $column->hasSummarizers());
    }

    /**
     * Both rows are wrapped as a subquery: an aggregate over a builder with a limit aggregates the
     * whole set and returns one row, reporting the total as the page.
     *
     * @param  Builder<covariant Model>  $sortedQuery  filtered and sorted, unpaginated
     * @return list<array{heading: string, values: array<string, mixed>}>
     */
    private function querySummaryRows(Builder $sortedQuery, int $page, int $perPage, bool $hasPages): array
    {
        $rows = [];

        // The page row first, narrow to wide, as in v5.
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
     * One combined aggregate select for every combinable summarizer, plus one query per using()
     * summarizer.
     *
     * @param  Builder<covariant Model>  $query
     * @return array<string, mixed>
     */
    private function queryValues(Builder $query): array
    {
        [$plan, $selects] = $this->summaryPlan($query);

        $aggregated = [];

        if ($selects !== []) {
            // newQuery() keeps the connection, grammar and processor, so a non-default connection
            // works. AggregateExpression, not selectRaw(): see that class for what is trusted.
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
     * A stable order, so the select and the read-back cannot drift; shared by the footer and the
     * per-group rows, so a group's summary is the footer's aggregates over fewer rows.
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
     * A summarizer with no aliases is a using() one, answered by $runUsing.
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
                    $cells[] = ['label' => $summarizer->getLabel(), 'value' => $formatted, 'attributes' => $summarizer->resolvedBag()];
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
     * Per-group summary rows, attached to the page's group descriptors. One extra query whatever
     * the group count: the footer's plan with a GROUP BY on the group key, since a group's total
     * spans pages. A using() summarizer runs once per group on the page, as in v5. Where several
     * stored values share a key (NULL and '', a boolean's false and NULL), that group is re-read in
     * one scoped query rather than merged by hand, which would be wrong for an average. A trailing
     * group continuing onto the next page gets its row where it ends, as in v5.
     *
     * ponytail: the grouped query aggregates EVERY group in the filtered set, as in v5, not only
     * the page's; restrict it with a whereIn over the page's raw keys if a table with very many
     * groups ever measures slow.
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
     * The one grouped read over the filtered set, shared by the summaries, the across-pages group
     * checkbox and groupsOnly(): each stored key value with one sample row, its count and the
     * plan's aggregates. A stored value is keyed by resolving one of its own rows as the page's
     * rows are (query, casts, accessors, relations), since hand normalisation missed JSON
     * booleans, relation casts and accessors. `byKey` lists, per resolved key, every stored value
     * it collects; `samples` holds each key's first sample.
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
     * The last run of its key on the page (a key can recur, as NULL and '' can under NULLS LAST),
     * and not a trailing run that continues onto the next page.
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
     * The records() twin: one page, so every descriptor gets its row, and a key closure works
     * because keys are read in PHP.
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

            $values = $this->summaryValuesOver($members);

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
     * The group key beside every column in a derived table, so the key is the row's own value (a
     * select alias, a JSON path, a prefixed connection's column all resolve). A relation path
     * selects the correlated scalar its ordering uses; `date()` takes the day.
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
     * Narrowed to the stored values one key collects.
     *
     * @param  list<mixed>  $stored
     */
    private function scopedGroupBase(QueryBuilder $keyed, array $stored, string $alias = 'oriel_group_summary'): QueryBuilder
    {
        return self::whereGroupKey($keyed->newQuery()->fromSub($keyed, $alias), $stored);
    }

    /**
     * As an Eloquent builder over the model's table, the contract a using() closure expects,
     * without global scopes (the rows already applied or deliberately removed them).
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
     * One row: a single page would duplicate the total.
     *
     * @param  list<array<string, mixed>>  $records
     * @return list<array{heading: string, values: array<string, mixed>}>
     */
    private function recordSummaryRows(array $records): array
    {
        if (! (bool) $this->evaluate($this->allSummary)) {
            return [];
        }

        $values = $this->summaryValuesOver(new Collection($records));

        return $values === [] ? [] : [[
            'heading' => $this->chrome('tables.summary_total'),
            'values' => $values,
        ]];
    }

    /**
     * The summary cells of the rows in hand, as the two records() paths read them: every
     * summarizer over the same collection, a cell only where it has something to say.
     *
     * @param  Collection<int, array<string, mixed>>  $records
     * @return array<string, mixed>
     */
    private function summaryValuesOver(Collection $records): array
    {
        $values = [];

        foreach ($this->summarizedColumns() as [$column, $summarizers]) {
            $cells = [];

            foreach ($summarizers as $summarizer) {
                $formatted = $summarizer->format($summarizer->summarizeRecords($records, $column->key));

                if ($formatted !== null) {
                    $cells[] = ['label' => $summarizer->getLabel(), 'value' => $formatted, 'attributes' => $summarizer->resolvedBag()];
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
     * One unlabelled summarizer emits a bare string; anything richer emits the {label, value} list
     * the renderer stacks.
     *
     * @param  list<array{label: string|null, value: string, attributes: array<string, mixed>|null}>  $cells
     * @return string|list<array{label?: string, value: string, extraAttributes?: object}>|null
     */
    private function summaryCell(array $cells): string|array|null
    {
        if ($cells === []) {
            return null;
        }

        if (count($cells) === 1 && $cells[0]['label'] === null && $cells[0]['attributes'] === null) {
            return $cells[0]['value'];
        }

        return array_map(
            static fn (array $cell): array => ($cell['label'] === null ? [] : ['label' => $cell['label']])
                + ['value' => $cell['value']]
                + ($cell['attributes'] === null ? [] : ['extraAttributes' => (object) $cell['attributes']]),
            $cells,
        );
    }

    /**
     * Keyed by declared position, so select aliases are stable and unique.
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
