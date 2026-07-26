<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Oriel\Oriel\Schema\Columns\Column;
use Oriel\Oriel\Schema\Columns\Summarizers\Summarizer;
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
        $grammar = $query->getQuery()->getGrammar();

        // One pass builds the whole plan: every combinable summarizer's aliased
        // expressions, in a stable order, so the single select below and the
        // read-back afterwards cannot drift apart.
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

        $values = [];

        foreach ($this->summarizedColumns() as $columnIndex => [$column]) {
            $cells = [];

            foreach ($plan[$columnIndex] ?? [] as $entry) {
                $summarizer = $entry['summarizer'];

                // No aliases means no aggregate expressions, which means a
                // using() summarizer: its own round-trip against a clone.
                $raw = $entry['aliases'] === []
                    ? $summarizer->summarizeQuery(clone $query, $column->key)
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
