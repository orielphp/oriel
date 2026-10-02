<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Contracts\ParsesFilterState;
use Oriel\Oriel\Schema\Enums\Width;
use Oriel\Oriel\Schema\QueryBuilder\Constraint;
use Oriel\Oriel\Schema\QueryBuilder\InvalidRuleTree;
use Oriel\Oriel\Schema\QueryBuilder\RuleTree;
use Oriel\Oriel\Schema\Support\GridVocabulary;

/**
 * The recursive rule-tree editor, v5's RuleBuilder. Its own node type rather than a nested Builder
 * as in v5: Builder refuses nesting, and owning the node drops v5's `data` wrapper and the
 * repeater level inside an `or`. A rule tree is filter state (query string, no error bag), not
 * form state, so it is not an OwnsSubtreeState field.
 */
final class RuleBuilder extends Field implements ParsesFilterState
{
    /** @var array<string, Constraint> */
    private array $constraints = [];

    private int $maxRules = RuleTree::DEFAULT_MAX_RULES;

    private int $maxNestingDepth = RuleTree::DEFAULT_MAX_NESTING_DEPTH;

    /**
     * Null when undeclared; never an empty array.
     *
     * @var int|non-empty-array<string, int>|null
     */
    private array|int|null $constraintPickerColumns = null;

    private ?Width $constraintPickerWidth = null;

    /**
     * Every column the tree can ask about comes from here.
     *
     * @param  array<array-key, mixed>  $constraints
     */
    public function constraints(array $constraints): static
    {
        $declared = [];

        foreach ($constraints as $constraint) {
            if (! $constraint instanceof Constraint) {
                throw new InvalidArgumentException(sprintf('A rule builder takes query builder constraints; %s is not one.', get_debug_type($constraint)));
            }

            if (array_key_exists($constraint->name(), $declared)) {
                throw new InvalidArgumentException(sprintf('The constraint "%s" is declared twice. A rule names its constraint, so two with one name make a rule ambiguous.', $constraint->name()));
            }

            if ($constraint->name() === RuleTree::OR_TYPE) {
                throw new InvalidArgumentException(sprintf('The constraint name "%s" is reserved: the rule tree spells its OR nodes with it, so a constraint of that name could never be addressed.', RuleTree::OR_TYPE));
            }

            $declared[$constraint->name()] = $constraint;
        }

        $this->constraints = $declared;

        return $this;
    }

    /** v5's maxRules(), bounded by default here where v5 leaves it null (see RuleTree). */
    public function maxRules(int $count): static
    {
        if ($count < 1) {
            throw new InvalidArgumentException(sprintf('maxRules(%d) allows no rules at all. Pass at least 1, or drop the call for the default of %d.', $count, RuleTree::DEFAULT_MAX_RULES));
        }

        $this->maxRules = $count;

        return $this;
    }

    /** v5's maxNestingDepth(). The root AND list is level 1, so 1 forbids OR groups. */
    public function maxNestingDepth(int $depth): static
    {
        if ($depth < 1) {
            throw new InvalidArgumentException(sprintf('maxNestingDepth(%d) allows no rules at all: the root list is level 1. Pass at least 1, or drop the call for the default of %d.', $depth, RuleTree::DEFAULT_MAX_NESTING_DEPTH));
        }

        $this->maxNestingDepth = $depth;

        return $this;
    }

    /**
     * v5's constraintPickerColumns(). The width lives here too, because this node serializes it
     * (v5 keeps it on its Builder).
     *
     * @param  int|array<string, int|null>  $columns
     */
    public function constraintPickerColumns(int|array $columns = 2): static
    {
        $this->constraintPickerColumns = GridVocabulary::normalizeColumns($columns);

        return $this;
    }

    /** The Width enum, where v5 takes a bare string, so an unknown token fails where it is written. */
    public function constraintPickerWidth(Width $width): static
    {
        $this->constraintPickerWidth = $width;

        return $this;
    }

    /**
     * The Builder's derivation: an undeclared width follows the largest column count; counts
     * outside 2 to 6 derive nothing.
     */
    private function resolvedConstraintPickerWidth(): ?string
    {
        if ($this->constraintPickerWidth !== null) {
            return $this->constraintPickerWidth->value;
        }

        if ($this->constraintPickerColumns === null) {
            return null;
        }

        $count = is_int($this->constraintPickerColumns)
            ? $this->constraintPickerColumns
            : max($this->constraintPickerColumns);

        return match ($count) {
            2 => Width::Medium->value,
            3 => Width::TwoExtraLarge->value,
            4 => Width::FourExtraLarge->value,
            5 => Width::SixExtraLarge->value,
            6 => Width::SevenExtraLarge->value,
            default => null,
        };
    }

    /**
     * @return array<string, Constraint>
     */
    public function declaredConstraints(): array
    {
        return $this->constraints;
    }

    /**
     * Whether a constraint reaches a relation and needs the table's model; false for scalar
     * constraints, which is why a records() table works.
     */
    public function needsModel(): bool
    {
        foreach ($this->constraints as $constraint) {
            if ($constraint->needsModel()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Runs before anything serializes or parses; a relationship path the model lacks is refused by
     * name.
     */
    public function bindModel(Model $model): void
    {
        foreach ($this->constraints as $constraint) {
            if ($constraint->needsModel()) {
                $constraint->bindModel($model);
            }
        }
    }

    public function filterStateName(): string
    {
        $name = $this->propValue('name');

        assert(is_string($name));

        return $name;
    }

    /**
     * The boundary reached from the filter's state parser.
     *
     * @throws InvalidRuleTree
     */
    public function parseFilterState(mixed $raw): ?RuleTree
    {
        $tree = RuleTree::fromState($raw, $this->constraints, $this->maxRules, $this->maxNestingDepth);

        return $tree->isEmpty() ? null : $tree;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function filterStateWire(mixed $parsed): array
    {
        return $parsed instanceof RuleTree ? $parsed->toWire() : [];
    }

    /**
     * @return array<string, mixed>
     */
    protected function resolveProps(): array
    {
        if ($this->constraints === []) {
            throw new InvalidArgumentException(sprintf('The rule builder "%s" declares no constraints, so it can build no rule. Call constraints([...]).', $this->filterStateName()));
        }

        $props = parent::resolveProps();

        $props['constraints'] = array_values(array_map(
            static fn (Constraint $constraint): array => $constraint->toArray(),
            $this->constraints,
        ));

        // Both bounds always travel: the client disables its add affordances at the limit.
        $props['maxRules'] = $this->maxRules;
        $props['maxNestingDepth'] = $this->maxNestingDepth;

        if ($this->constraintPickerColumns !== null) {
            $props['constraintPickerColumns'] = $this->constraintPickerColumns;
        }

        $pickerWidth = $this->resolvedConstraintPickerWidth();

        if ($pickerWidth !== null) {
            $props['constraintPickerWidth'] = $pickerWidth;
        }

        $props['translations'] = [
            'addRule' => $this->chrome('query-builder.add_rule'),
            'addGroup' => $this->chrome('query-builder.add_group'),
            'removeRule' => $this->chrome('query-builder.remove_rule'),
            'removeGroup' => $this->chrome('query-builder.remove_group'),
            'constraintPicker' => $this->chrome('query-builder.constraint_picker'),
            'operatorLabel' => $this->chrome('query-builder.operator_label'),
            'empty' => $this->chrome('query-builder.empty'),
            'and' => $this->chrome('query-builder.and'),
            'or' => $this->chrome('query-builder.or'),
            'group' => $this->chrome('query-builder.group'),
            'rule' => $this->chrome('query-builder.rule'),
            'maxRulesReached' => $this->chrome('query-builder.max_rules_reached', ['count' => $this->maxRules]),
            // The count is the client's, so these travel as a template and a word.
            'incompleteRules' => $this->chrome('query-builder.incomplete_rules'),
            'incompleteRule' => $this->chrome('query-builder.incomplete_rule'),
        ];

        return $props;
    }

    protected function type(): string
    {
        return 'rule-builder';
    }

    protected function drawsInlineLabel(): bool
    {
        return false;
    }
}
