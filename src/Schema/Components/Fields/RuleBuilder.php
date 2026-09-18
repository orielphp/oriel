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
 * The recursive rule-tree editor (ADR-0054), mirroring Filament v5's
 * `Filament\QueryBuilder\Forms\Components\RuleBuilder`.
 *
 * v5's `RuleBuilder extends Builder`, so its tree is a Builder whose blocks are
 * the constraints plus one special `or` block, and the nesting runs Builder →
 * Block → Repeater → Builder. ORIEL'S RULE BUILDER IS ITS OWN NODE TYPE, and
 * that is a correction to the depth election's own sizing premise rather than a
 * preference. The election read v5's `extends Builder` and concluded Oriel had
 * already shipped the recursion in ADR-0043. It had not: ADR-0043 shipped a
 * FLAT Builder and refuses nesting outright, through
 * `ExpandsItemSchemas::guardNoNestedSubtreeState()` and four tests
 * (`tests/BuilderFieldTest.php:285-314`), because index-stable error routing
 * across two levels was unverified. The shape v5 nests with is precisely the
 * shape that guard exists to reject, so riding the Builder here would mean
 * punching a hole in a deliberate refusal to reuse machinery that does not fit.
 *
 * Owning the node type instead costs one adapter and buys a shape with no
 * Builder vestiges: no `data` wrapper around each rule (v5 carries one because
 * a Builder row IS `{type, data}`), and no repeater level inside an `or` node.
 *
 * A rule tree is NOT form state. It is filter state: it travels in the query
 * string, it is never submitted through a form POST, and it carries no
 * validation error bag. That is why it is not an `OwnsSubtreeState` field and
 * why the guard above does not apply to it.
 */
final class RuleBuilder extends Field implements ParsesFilterState
{
    /** @var array<string, Constraint> */
    private array $constraints = [];

    private int $maxRules = RuleTree::DEFAULT_MAX_RULES;

    private int $maxNestingDepth = RuleTree::DEFAULT_MAX_NESTING_DEPTH;

    /**
     * The constraint menu's own column count, normalized, or null when
     * undeclared. Never an empty array; see GridVocabulary::normalizeColumns().
     *
     * @var int|non-empty-array<string, int>|null
     */
    private array|int|null $constraintPickerColumns = null;

    private ?Width $constraintPickerWidth = null;

    /**
     * The authored vocabulary. Every column this tree can ever ask about comes
     * from here and from nowhere else (ADR-0054 D2).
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

    /**
     * The most leaf rules a submitted tree may carry, Filament v5's
     * `maxRules()`. Bounded by DEFAULT here, where v5 leaves it null; see the
     * trust statement on RuleTree.
     */
    public function maxRules(int $count): static
    {
        if ($count < 1) {
            throw new InvalidArgumentException(sprintf('maxRules(%d) allows no rules at all. Pass at least 1, or drop the call for the default of %d.', $count, RuleTree::DEFAULT_MAX_RULES));
        }

        $this->maxRules = $count;

        return $this;
    }

    /**
     * How many levels of OR nesting a submitted tree may carry, v5's
     * `maxNestingDepth()`. The root AND-list is level 1, so 1 forbids OR
     * groups entirely and the client stops offering them.
     */
    public function maxNestingDepth(int $depth): static
    {
        if ($depth < 1) {
            throw new InvalidArgumentException(sprintf('maxNestingDepth(%d) allows no rules at all: the root list is level 1. Pass at least 1, or drop the call for the default of %d.', $depth, RuleTree::DEFAULT_MAX_NESTING_DEPTH));
        }

        $this->maxNestingDepth = $depth;

        return $this;
    }

    /**
     * Lay the constraint menu out in tracks, v5's `constraintPickerColumns()`.
     *
     * v5 keeps this vocabulary on TWO doors and they are not the same: the form
     * component has columns only and delegates to the Builder it extends
     * (`query-builder/src/Forms/Components/RuleBuilder.php:188`), while the
     * table filter owns both and forwards them into that Builder
     * (`tables/src/Filters/QueryBuilder.php:287,324,52-53`), all at v5.8.2
     * (`7f52d19`). Oriel's rule builder does not extend its Builder — it is its
     * own node type, for the reason this class's own docblock states — so the
     * width lands here as well as on the filter. That is a deliberate
     * divergence: the width has to sit on the node that serializes it.
     *
     * @param  int|array<string, int|null>  $columns
     */
    public function constraintPickerColumns(int|array $columns = 2): static
    {
        $this->constraintPickerColumns = GridVocabulary::normalizeColumns($columns);

        return $this;
    }

    /**
     * The constraint menu's width, over the same bounded Width vocabulary the
     * Builder's block picker speaks. v5 types its filter-side setter on a bare
     * string (`tables/src/Filters/QueryBuilder.php:324`); Oriel keeps the enum,
     * as it already does for `blockPickerWidth()`, so an unknown token is an
     * error where it is written rather than a class the renderer cannot map.
     */
    public function constraintPickerWidth(Width $width): static
    {
        $this->constraintPickerWidth = $width;

        return $this;
    }

    /**
     * The Builder's derivation, shared rather than re-invented: an undeclared
     * width follows the largest declared column count, and a count outside 2-6
     * derives nothing, so a one-column menu keeps its own default width.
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
     * Whether any declared constraint reaches a RELATION and so cannot
     * serialize or parse until it has been told the table's model (ADR-0054
     * slice 2). False for a tree of scalar constraints, which is why an
     * existing query builder needs no model and keeps working on a records()
     * table.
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
     * Binds the table's model to every constraint that asked for one, BEFORE
     * anything serializes or resolves a request value. A relationship path the
     * model does not have is refused here, by name, which is the earliest point
     * at which it can be: the constraint is authored against a model it is not
     * handed until the table owns it.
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
     * The boundary, reached from the filter's state parser. Both authoring
     * surfaces arrive here (ADR-0054 D3).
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

        // Both bounds ride the wire unconditionally, defaults included: the
        // client disables its add-rule and add-group affordances at the limit,
        // and a client that had to guess the default would drift from the
        // server the moment the default moved.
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
            // ADR-0054 D2 (2026-08-08). The count is the client's to know, so
            // these ride as a template and a word rather than as resolved text.
            'incompleteRules' => $this->chrome('query-builder.incomplete_rules'),
            'incompleteRule' => $this->chrome('query-builder.incomplete_rule'),
        ];

        return $props;
    }

    protected function type(): string
    {
        return 'rule-builder';
    }
}
