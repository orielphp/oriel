<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Filters;

use Illuminate\Database\Eloquent\Builder;
use Oriel\Oriel\Schema\Components\Fields\RuleBuilder;
use Oriel\Oriel\Schema\Enums\Width;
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
     * v5 puts the constraint menu's layout on this door as well as on the field
     * (`tables/src/Filters/QueryBuilder.php:287,324` at v5.8.2), forwarding both
     * into the rule builder it composes, which is exactly what these do.
     *
     * @param  int|array<string, int|null>  $columns
     */
    public function constraintPickerColumns(int|array $columns = 2): static
    {
        $this->ruleBuilder->constraintPickerColumns($columns);

        return $this;
    }

    /** @see RuleBuilder::constraintPickerWidth() */
    public function constraintPickerWidth(Width $width): static
    {
        $this->ruleBuilder->constraintPickerWidth($width);

        return $this;
    }

    /**
     * This filter's rule builder is composed privately rather than through
     * schema(), so the schema walk that finds a hand-composed one finds nothing
     * here. Named explicitly, so both doors are bound by the one caller.
     *
     * @return list<RuleBuilder>
     */
    public function ruleBuilders(): array
    {
        return [$this->ruleBuilder];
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
        return $this->label ?? $this->chrome('query-builder.label');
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
