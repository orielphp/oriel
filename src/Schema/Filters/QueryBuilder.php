<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Filters;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Components\Fields\RuleBuilder;
use Oriel\Oriel\Schema\Enums\Width;
use Oriel\Oriel\Schema\QueryBuilder\InvalidRuleTree;
use Oriel\Oriel\Schema\QueryBuilder\RuleTree;

/**
 * The composable constraint filter. It compiles nothing itself: it composes a RuleBuilder and
 * delegates to it, so the boundary lives in RuleTree and the RuleBuilder is its only caller.
 * `Filter::make(...)->schema([RuleBuilder::make('rules')...])` reaches the same parser through
 * ParsesFilterState, so neither surface can drift from the other's checks. The default name is
 * `queryBuilder`.
 */
final class QueryBuilder extends BaseFilter
{
    public const string RULES_FIELD = 'rules';

    private RuleBuilder $ruleBuilder;

    private ?Closure $maxRulesClosure = null;

    private ?Closure $maxNestingDepthClosure = null;

    private ?Closure $constraintPickerColumnsClosure = null;

    private ?Closure $constraintPickerWidthClosure = null;

    /** Defaults the name to `queryBuilder`, as in v5; the other filters have no default name. */
    #[\Override]
    public static function make(?string $name = null): static
    {
        $filter = new self($name ?? 'queryBuilder');
        $filter->ruleBuilder = RuleBuilder::make(self::RULES_FIELD);
        $filter->configure();

        return $filter;
    }

    /** Full width, as in v5: a rule tree in one cell of a row would be unusable. */
    #[\Override]
    protected function defaultColumnSpan(): array
    {
        return ['default' => 'full'];
    }

    /**
     * @param  array<array-key, mixed>  $constraints
     */
    public function constraints(array $constraints): static
    {
        $this->ruleBuilder->constraints($constraints);

        return $this;
    }

    /** A Closure resolves when the filter serializes, parses a request or draws its chips. */
    public function maxRules(int|Closure $count): static
    {
        $this->maxRulesClosure = $count instanceof Closure ? $count : null;

        if (! $count instanceof Closure) {
            $this->ruleBuilder->maxRules($count);
        }

        return $this;
    }

    public function maxNestingDepth(int|Closure $depth): static
    {
        $this->maxNestingDepthClosure = $depth instanceof Closure ? $depth : null;

        if (! $depth instanceof Closure) {
            $this->ruleBuilder->maxNestingDepth($depth);
        }

        return $this;
    }

    /**
     * The constraint menu's layout, forwarded into the rule builder this filter composes: v5 puts
     * it on this filter as well as on the field.
     *
     * @param  int|array<string, int|null>|Closure  $columns
     */
    public function constraintPickerColumns(int|array|Closure $columns = 2): static
    {
        $this->constraintPickerColumnsClosure = $columns instanceof Closure ? $columns : null;

        if (! $columns instanceof Closure) {
            $this->ruleBuilder->constraintPickerColumns($columns);
        }

        return $this;
    }

    /** @see RuleBuilder::constraintPickerWidth() */
    public function constraintPickerWidth(Width|Closure $width): static
    {
        $this->constraintPickerWidthClosure = $width instanceof Closure ? $width : null;

        if (! $width instanceof Closure) {
            $this->ruleBuilder->constraintPickerWidth($width);
        }

        return $this;
    }

    /**
     * Hands the rule builder what each Closure setting resolves to, before anything reads the
     * builder. A literal went in at the call, so only a Closure is asked here, and what it returns
     * meets the same checks a literal does.
     */
    private function resolveClosureSettings(): void
    {
        if ($this->maxRulesClosure !== null) {
            $count = $this->evaluate($this->maxRulesClosure);

            $this->ruleBuilder->maxRules(is_int($count) ? $count : throw self::notResolved('maxRules()', 'an integer', $count));
        }

        if ($this->maxNestingDepthClosure !== null) {
            $depth = $this->evaluate($this->maxNestingDepthClosure);

            $this->ruleBuilder->maxNestingDepth(is_int($depth) ? $depth : throw self::notResolved('maxNestingDepth()', 'an integer', $depth));
        }

        if ($this->constraintPickerColumnsClosure !== null) {
            $columns = $this->evaluate($this->constraintPickerColumnsClosure);

            if (! is_int($columns) && ! is_array($columns)) {
                throw self::notResolved('constraintPickerColumns()', 'an integer or a map of breakpoints', $columns);
            }

            /** @var int|array<string, int|null> $columns */
            $this->ruleBuilder->constraintPickerColumns($columns);
        }

        if ($this->constraintPickerWidthClosure !== null) {
            $resolved = $this->evaluate($this->constraintPickerWidthClosure);
            $width = is_string($resolved) ? Width::tryFrom($resolved) : $resolved;

            $this->ruleBuilder->constraintPickerWidth($width instanceof Width ? $width : throw self::notResolved('constraintPickerWidth()', 'a Width case or its string', $resolved));
        }
    }

    private static function notResolved(string $setter, string $expected, mixed $given): InvalidArgumentException
    {
        return new InvalidArgumentException(sprintf('The %s closure on a query builder filter must resolve to %s, got %s.', $setter, $expected, get_debug_type($given)));
    }

    /**
     * This filter's rule builder is composed privately rather than through schema(), so the schema
     * walk finds nothing here; it is named explicitly so both surfaces are bound by the one
     * caller.
     *
     * @return list<RuleBuilder>
     */
    #[\Override]
    public function ruleBuilders(): array
    {
        return [$this->ruleBuilder];
    }

    /**
     * The tree is the filter's whole state, so a filter-level default() could describe nothing a
     * tree does not; v5 offers none either.
     */
    #[\Override]
    public function defaultValue(): mixed
    {
        return null;
    }

    /**
     * v5 labels this filter from its translation key rather than the name, so
     * `Str::headline('queryBuilder')` would read "Query Builder" where v5 reads "Query builder".
     */
    #[\Override]
    protected function resolvedLabel(): string
    {
        return $this->resolvedLabelOr(fn (): string => $this->chrome('query-builder.label'));
    }

    /**
     * @param  array<array-key, mixed>  $raw
     *
     * @throws InvalidRuleTree
     */
    #[\Override]
    protected function parseTypedState(array $raw): ?RuleTree
    {
        $this->resolveClosureSettings();

        return $this->ruleBuilder->parseFilterState($raw[self::RULES_FIELD] ?? null);
    }

    /**
     * @return array<string, mixed>
     */
    #[\Override]
    protected function typedWireValue(mixed $applied): array
    {
        if (! $applied instanceof RuleTree) {
            return [];
        }

        return [self::RULES_FIELD => $applied->toWire()];
    }

    /**
     * One chip per top-level rule, each removing that rule, with no filter-label prefix, as in v5.
     * The summary reads the rule builder's own vocabulary, so a select setting names its option
     * label rather than its stored value.
     */
    #[\Override]
    protected function defaultIndicators(mixed $applied, array $state): array
    {
        $this->resolveClosureSettings();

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
    #[\Override]
    protected function indicatorFieldNames(mixed $applied): array
    {
        $tree = $this->wireValue($applied)[self::RULES_FIELD] ?? [];

        return is_array($tree) ? array_map('strval', array_keys($tree)) : [];
    }

    /**
     * A node's summary: "{constraint} {operator} {values}" for a rule, an OR block's groups joined
     * by the "or" word with a multi-rule group in parentheses, and a nested multi-group block
     * parenthesised too below the top level, as in v5.
     *
     * @param  array<array-key, mixed>  $node
     * @param  array<array-key, mixed>  $constraints
     */
    private static function summarise(array $node, array $constraints, string $and, string $or, int $depth): string
    {
        return ($node['type'] ?? null) === 'or'
            ? self::summariseOr($node, $constraints, $and, $or, $depth)
            : self::summariseRule($node, $constraints);
    }

    /**
     * @param  array<array-key, mixed>  $node
     * @param  array<array-key, mixed>  $constraints
     */
    private static function summariseOr(array $node, array $constraints, string $and, string $or, int $depth): string
    {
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

    /**
     * @param  array<array-key, mixed>  $node
     * @param  array<array-key, mixed>  $constraints
     */
    private static function summariseRule(array $node, array $constraints): string
    {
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
     * One setting's value, a select setting's members read through their option labels.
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

    #[\Override]
    public function apply(Builder $query, mixed $value): Builder
    {
        return $value instanceof RuleTree ? $value->apply($query) : $query;
    }

    /**
     * A rule tree compiles to WHERE clauses, so it is Builder-bound: a records() table declaring
     * one fails loudly at resolution rather than silently over-matching.
     */
    #[\Override]
    public function supportsInMemory(): bool
    {
        return false;
    }

    #[\Override]
    public function matchesRecord(array $record, mixed $value): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    #[\Override]
    public function toArray(): array
    {
        $this->resolveClosureSettings();

        return $this->withSharedWire([
            'name' => $this->name,
            'label' => $this->resolvedLabel(),
            'type' => 'query-builder',
            // The rule builder rides the `schema` key a schema filter uses, so the renderer draws
            // it through its node registry.
            'schema' => [$this->ruleBuilder->toNode()],
        ]);
    }
}
