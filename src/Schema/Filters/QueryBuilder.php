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

    /**
     * One chip per TOP-LEVEL rule, each removing that rule (v5's granularity,
     * `QueryBuilder.php:76-146` at v5.8.4), with no filter-label prefix. The
     * summary reads the rule builder's own vocabulary, so a select setting names
     * its option label rather than its stored value.
     *
     * ADR-0054 D3 moved this summary to the client; ADR-0097 D2 brings it back,
     * because the server now writes every chip.
     */
    protected function defaultIndicators(mixed $applied, array $state): array
    {
        $tree = $state[self::RULES_FIELD] ?? [];
        $node = $this->ruleBuilder->toNode();
        $props = is_array($node['props'] ?? null) ? $node['props'] : [];
        $constraints = is_array($props['constraints'] ?? null) ? $props['constraints'] : [];
        $words = is_array($props['translations'] ?? null) ? $props['translations'] : [];
        $and = is_string($words['and'] ?? null) ? $words['and'] : 'and';
        $or = is_string($words['or'] ?? null) ? $words['or'] : 'or';
        $indicators = [];

        foreach (is_array($tree) ? $tree : [] as $index => $node) {
            $summary = is_array($node) ? self::summarise($node, $constraints, $and, $or, 1) : '';

            if ($summary !== '') {
                $indicators[] = Indicator::make($summary)->removeField((string) $index);
            }
        }

        return $indicators;
    }

    /** A query builder's chip removes one top-level rule, named by its index. */
    protected function indicatorFieldNames(mixed $applied): array
    {
        $tree = $this->wireValue($applied)[self::RULES_FIELD] ?? [];

        return is_array($tree) ? array_map('strval', array_keys($tree)) : [];
    }

    /**
     * A node's summary: "{constraint} {operator} {values}" for a rule, an OR
     * block's groups joined by the "or" word with a multi-rule group in
     * parentheses, and a NESTED multi-group block parenthesised too, as v5's
     * `getRuleSummaries()` does below the top level.
     *
     * @param  array<array-key, mixed>  $node
     * @param  array<array-key, mixed>  $constraints
     */
    private static function summarise(array $node, array $constraints, string $and, string $or, int $depth): string
    {
        if (($node['type'] ?? null) === 'or') {
            $groups = [];

            foreach (is_array($node['groups'] ?? null) ? $node['groups'] : [] as $group) {
                $parts = [];

                foreach (is_array($group) && is_array($group['rules'] ?? null) ? $group['rules'] : [] as $rule) {
                    $part = is_array($rule) ? self::summarise($rule, $constraints, $and, $or, $depth + 1) : '';

                    if ($part !== '') {
                        $parts[] = $part;
                    }
                }

                if ($parts !== []) {
                    $groups[] = count($parts) > 1 ? '('.implode(" {$and} ", $parts).')' : $parts[0];
                }
            }

            $summary = implode(" {$or} ", $groups);

            return $depth > 1 && count($groups) > 1 ? "({$summary})" : $summary;
        }

        $name = $node['operator'] ?? '';
        $inverse = is_string($name) && str_ends_with($name, '.inverse');
        $base = is_string($name) ? ($inverse ? substr($name, 0, -8) : $name) : '';

        foreach ($constraints as $constraint) {
            if (! is_array($constraint) || ($constraint['name'] ?? null) !== ($node['type'] ?? null)) {
                continue;
            }

            foreach (is_array($constraint['operators'] ?? null) ? $constraint['operators'] : [] as $operator) {
                if (! is_array($operator) || ($operator['name'] ?? null) !== $base) {
                    continue;
                }

                $label = $inverse ? ($operator['inverseLabel'] ?? $operator['label'] ?? '') : ($operator['label'] ?? '');
                $parts = [is_string($constraint['label'] ?? null) ? $constraint['label'] : '', mb_strtolower(is_string($label) ? $label : '')];
                $settings = is_array($node['settings'] ?? null) ? $node['settings'] : [];

                foreach (is_array($operator['settings'] ?? null) ? $operator['settings'] : [] as $setting) {
                    $value = self::settingSummary(is_array($setting) ? $setting : [], $settings);

                    if ($value !== '') {
                        $parts[] = $value;
                    }
                }

                return implode(' ', $parts);
            }
        }

        return '';
    }

    /**
     * One setting's value, a select setting's members read through its option
     * labels.
     *
     * @param  array<array-key, mixed>  $setting
     * @param  array<array-key, mixed>  $settings
     */
    private static function settingSummary(array $setting, array $settings): string
    {
        $props = is_array($setting['props'] ?? null) ? $setting['props'] : [];
        $value = is_string($props['name'] ?? null) ? ($settings[$props['name']] ?? null) : null;
        $labels = [];

        foreach (is_array($props['options'] ?? null) ? $props['options'] : [] as $option) {
            if (is_array($option) && is_scalar($option['value'] ?? null) && is_string($option['label'] ?? null)) {
                $labels[(string) $option['value']] = $option['label'];
            }
        }

        $members = [];

        foreach (is_array($value) ? $value : ($value === null ? [] : [$value]) as $member) {
            if (is_scalar($member)) {
                $members[] = $labels[(string) $member] ?? (string) $member;
            }
        }

        return implode(', ', $members);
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
