<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Filters;

use Illuminate\Database\Eloquent\Builder;
use Oriel\Oriel\Schema\Components\Fields\RuleBuilder;
use Oriel\Oriel\Schema\QueryBuilder\InvalidRuleTree;
use Oriel\Oriel\Schema\QueryBuilder\RuleTree;

/**
 * The composable constraint filter (ADR-0054), mirroring Filament v5's
 * `Filament\Tables\Filters\QueryBuilder`. The front door of the two authoring
 * surfaces D3 elected.
 *
 * It owns no compilation of its own. It composes a RuleBuilder and delegates
 * to it, which is what makes "two surfaces" safe: the boundary lives in
 * RuleTree, the RuleBuilder is the only thing that calls it, and this filter is
 * the only thing that composes a RuleBuilder implicitly. An author who
 * hand-composes `Filter::make(...)->schema([RuleBuilder::make('rules')...])`
 * reaches the identical parser through ADR-0054's ParsesFilterState seam, so
 * neither door can drift from the other's checks.
 *
 * v5's default filter name is `queryBuilder` (`getDefaultName()`), reproduced.
 */
final class QueryBuilder extends BaseFilter
{
    public const string RULES_FIELD = 'rules';

    private RuleBuilder $ruleBuilder;

    /**
     * v5's default name, so `QueryBuilder::make()` reads the same in both
     * frameworks. Oriel's other filters require a name because they have no
     * default to borrow; this one does.
     */
    public static function make(?string $name = null): static
    {
        $filter = new self($name ?? 'queryBuilder');
        $filter->ruleBuilder = RuleBuilder::make(self::RULES_FIELD);

        return $filter;
    }

    /**
     * @param  array<array-key, mixed>  $constraints
     */
    public function constraints(array $constraints): static
    {
        $this->ruleBuilder->constraints($constraints);

        return $this;
    }

    public function maxRules(int $count): static
    {
        $this->ruleBuilder->maxRules($count);

        return $this;
    }

    public function maxNestingDepth(int $depth): static
    {
        $this->ruleBuilder->maxNestingDepth($depth);

        return $this;
    }

    /**
     * The tree is the filter's whole state, so there is nothing a filter-level
     * default() could describe that a tree does not, and v5 offers none either.
     */
    public function defaultValue(): mixed
    {
        return null;
    }

    /**
     * v5 labels this filter from its own translation key rather than from the
     * name (`QueryBuilder::setUp()`, v5.7.6), so `Str::headline('queryBuilder')`
     * would read "Query Builder" where v5 reads "Query builder".
     */
    protected function resolvedLabel(): string
    {
        return $this->label ?? (string) trans('oriel::query-builder.label');
    }

    /**
     * @param  array<array-key, mixed>  $raw
     *
     * @throws InvalidRuleTree
     */
    protected function parseTypedState(array $raw): ?RuleTree
    {
        return $this->ruleBuilder->parseFilterState($raw[self::RULES_FIELD] ?? null);
    }

    /**
     * @return array<string, mixed>
     */
    protected function typedWireValue(mixed $applied): array
    {
        if (! $applied instanceof RuleTree) {
            return [];
        }

        return [self::RULES_FIELD => $applied->toWire()];
    }

    public function apply(Builder $query, mixed $value): Builder
    {
        return $value instanceof RuleTree ? $value->apply($query) : $query;
    }

    /**
     * A rule tree compiles to WHERE clauses over the query, so it is
     * Builder-bound in the ADR-0030 D7 sense: a records() table declaring one
     * fails loudly at resolution rather than silently over-matching.
     */
    public function supportsInMemory(): bool
    {
        return false;
    }

    public function matchesRecord(array $record, mixed $value): bool
    {
        return true;
    }

    /**
     * The rule tree's summary, for the filter chip. v5 emits one indicator per
     * TOP-LEVEL rule, individually removable through a QueryBuilder-specific
     * branch in `removeTableFilter()` that unsets that rule's key
     * (`Tables/Concerns/HasFilters.php:78-95`, v5.7.6). Oriel emits ONE chip for
     * the whole tree, and the difference is forced rather than chosen: Oriel's
     * chips are built client-side from the filter's wire value
     * (`OrielTableFilterChips.vue`), and the client already holds the tree, so
     * per-rule removal is a local edit to a structure it owns rather than a
     * server round trip. Per-rule chips are filed with the relationship slice.
     */
    public function summaryFor(mixed $applied): ?string
    {
        if (! $applied instanceof RuleTree || $applied->isEmpty()) {
            return null;
        }

        $summary = $applied->summary();

        return $summary === '' ? null : $summary;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'label' => $this->resolvedLabel(),
            'type' => 'query-builder',
            // The rule builder rides in the same `schema` key a schema filter
            // uses, so the renderer's filter surface renders it through the
            // node registry it already has rather than through a second path.
            'schema' => [$this->ruleBuilder->toNode()],
        ];
    }
}
