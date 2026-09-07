<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\QueryBuilder;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;
use Oriel\Oriel\Schema\Concerns\ResolvesChrome;

/**
 * One filterable attribute a query builder offers, and the operators it can be
 * compared with (ADR-0054 D3). Mirrors Filament v5's
 * `Filament\QueryBuilder\Constraints\Constraint`.
 *
 * A constraint is the AUTHORED half of the boundary. Its `attribute()` is the
 * only place a column name ever comes from: a rule on the wire names a
 * constraint, and the constraint names the column, so no client input reaches a
 * column position (ADR-0054 D2, extending ADR-0011 D3). This is the same shape
 * v5 uses, and it is the part of v5's model Oriel keeps unchanged.
 *
 * Relationship-qualified attributes (v5's dotted `author.name`, which its
 * `queriesRelationships()` detects and wraps in `whereHas`) are NOT in this
 * slice; a dotted attribute is refused at construction rather than silently
 * treated as a column. The relationship constraint family is filed as slice 2.
 */
abstract class Constraint
{
    use ResolvesChrome;

    protected ?string $label = null;

    protected ?string $icon = null;

    protected bool $nullable = false;

    protected string $attribute;

    /**
     * The author's restriction, or null for the family's whole vocabulary.
     * Stored as NAMES rather than as a built list because the family's own
     * operators are built late: a Select constraint's settings depend on
     * multiple(), which may be called after operators().
     *
     * @var list<string>|null
     */
    private ?array $restrictedTo = null;

    final protected function __construct(protected readonly string $name)
    {
        if ($name === '') {
            throw new InvalidArgumentException('A query builder constraint requires a non-empty name.');
        }

        if (str_contains($name, '.') && ! $this->namesAPath()) {
            throw new InvalidArgumentException(sprintf('The constraint name "%s" contains a dot, which reads as a relationship path. Name the constraint plainly and point it at the column with attribute(), or use a RelationshipConstraint if you meant a relation.', $name));
        }

        $this->attribute = $name;
    }

    /**
     * Whether this family's NAME is a relationship path rather than a plain
     * label. Only the relationship family says yes, and it says yes so that
     * `RelationshipConstraint::make('owner.team')` can nest the way v5 does
     * (`IsRelatedToOperator::getRelationship()` explodes on `.` and walks each
     * segment, v5.7.6). Nothing in the rule tree reads a dot: a rule's `type`
     * is an equality-compared key, so a dotted one addresses fine.
     */
    protected function namesAPath(): bool
    {
        return false;
    }

    public static function make(string $name): static
    {
        return new static($name);
    }

    /**
     * The column this constraint filters on, when it differs from the name.
     * Filament v5's `attribute()`.
     */
    public function attribute(string $column): static
    {
        if ($column === '') {
            throw new InvalidArgumentException(sprintf('The constraint "%s" was given an empty attribute.', $this->name));
        }

        if (str_contains($column, '.')) {
            throw new InvalidArgumentException(sprintf('The constraint "%s" was given the dotted attribute "%s". v5 reads a dot as a relationship path and wraps the comparison in whereHas; this slice ships scalar columns only, and treating the dot as a column name would build a query against a column that does not exist. The relationship constraint family is filed as the next slice.', $this->name, $column));
        }

        $this->attribute = $column;

        return $this;
    }

    public function label(?string $label): static
    {
        $this->label = $label;

        return $this;
    }

    /**
     * An icon from the ADR-0024 D3 curated registry, shown beside the
     * constraint in the picker. No default: v5 defaults each family to a
     * Heroicon, and Oriel's registry is deliberately opt-in, so shipping five
     * new registry entries for decoration is the kind of churn ADR-0024 D3
     * declined. An author who registers icons can name one here.
     */
    public function icon(?string $icon): static
    {
        $this->icon = $icon;

        return $this;
    }

    /**
     * Offers the shared `isFilled` operator, Filament v5's `nullable()`. On a
     * non-nullable column the operator is not offered, so a rule naming it is
     * refused by the boundary exactly as an undeclared operator is.
     */
    public function nullable(bool $condition = true): static
    {
        $this->nullable = $condition;

        return $this;
    }

    /**
     * Restricts the operator list to the named operators, in the given order.
     *
     * DIVERGENCE from v5, which takes operator INSTANCES or class-strings here.
     * See the note on Operator: no slice-1 operator has an author-facing class
     * name, so taking names keeps one vocabulary across PHP, the wire and the
     * URL. An unknown name is author misuse and throws, rather than quietly
     * producing a constraint with fewer operators than the author asked for.
     *
     * @param  list<string>  $names
     */
    public function operators(array $names): static
    {
        if ($names === []) {
            throw new InvalidArgumentException(sprintf('The constraint "%s" was restricted to no operators, which leaves a rule that can never be completed. Drop the call or name at least one.', $this->name));
        }

        $available = $this->buildOperators();

        foreach ($names as $wanted) {
            if (! array_key_exists($wanted, $available)) {
                throw new InvalidArgumentException(sprintf('The constraint "%s" has no operator "%s". It offers: %s.', $this->name, $wanted, implode(', ', array_keys($available))));
            }
        }

        $this->restrictedTo = $names;

        return $this;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function attributeName(): string
    {
        return $this->attribute;
    }

    /**
     * The operators this constraint actually offers. `isFilled` rides only a
     * nullable constraint, which is why the list is filtered here rather than
     * at construction: nullable() may be called after operators().
     *
     * @return array<string, Operator>
     */
    public function availableOperators(): array
    {
        $operators = $this->buildOperators();

        if ($this->restrictedTo !== null) {
            $restricted = [];

            foreach ($this->restrictedTo as $name) {
                $restricted[$name] = $operators[$name];
            }

            $operators = $restricted;
        }

        if ($this->nullable) {
            return $operators;
        }

        return array_filter(
            $operators,
            static fn (Operator $operator): bool => $operator->name !== SharedOperators::IS_FILLED,
        );
    }

    public function operator(string $name): ?Operator
    {
        return $this->availableOperators()[$name] ?? null;
    }

    /**
     * The operator vocabulary before the nullable filter, built fresh each call
     * so a restriction never mutates the family's own definition.
     *
     * @return array<string, Operator>
     */
    private function buildOperators(): array
    {
        $operators = [];

        foreach ([...$this->defaultOperators(), $this->isFilledOperator()] as $operator) {
            $operators[$operator->name] = $operator;
        }

        return $operators;
    }

    /**
     * The family's reading of "filled". Only text overrides it; see the
     * divergence recorded on SharedOperators::isFilled().
     */
    protected function isFilledOperator(): Operator
    {
        return SharedOperators::isFilled();
    }

    /**
     * The family's own operators, in the order v5 registers them. `isFilled` is
     * appended by buildOperators() and must not appear here.
     *
     * @return list<Operator>
     */
    abstract protected function defaultOperators(): array;

    /**
     * The option values this constraint declares, which the boundary checks an
     * Option setting's membership against. Empty on every family but Select,
     * whose override supplies them.
     *
     * Named for what it IS rather than mirroring v5's `getOptions()`, because
     * `options()` is the SETTER on SelectConstraint (v5's name, standing rule 1)
     * and a getter of the same name cannot coexist with it.
     *
     * @return list<mixed>
     */
    public function optionWhitelist(): array
    {
        return [];
    }

    /**
     * Whether this constraint's vocabulary includes the time-precision members,
     * which widens both the preset list and the unit list a submitted setting
     * may name (`DatePreset::vocabulary()`, `DateUnit::isTimeUnit()`).
     *
     * Declared here rather than type-tested at the two call sites, following the
     * hook `resolveRelatedKeys()` established. It defaults to false rather than
     * refusing, which is where it parts company with that hook: a constraint
     * that filters a column genuinely HAS no time component, so false is the
     * true answer, whereas the same constraint genuinely cannot answer for a
     * related key, so answering at all would be a lie.
     */
    public function hasTime(): bool
    {
        return false;
    }

    /**
     * Whether this constraint cannot serialize or parse until it has been told
     * the table's model. True only for the families that reach a RELATION: the
     * relationship family always, and a number constraint whose attribute is
     * relationship-qualified. `HasFilters::prepareFilters()` binds them all
     * before anything else touches a filter, and refuses loudly on a records()
     * table where there is no model to bind (ADR-0030 D4's precedent).
     */
    public function needsModel(): bool
    {
        return false;
    }

    /**
     * Binds the table's model, resolving the relation and refusing an unknown
     * one by name (the ADR-0037 refusal style). A no-op on every family that
     * filters a plain column.
     *
     * @param  Model  $model  the table's own model
     */
    public function bindModel(Model $model): void {}

    /**
     * Resolves a submitted related-record KEY against the constraint's own
     * authored, scoped relationship query, returning the key when it exists
     * there and null when it does not (ADR-0054 D2, extended for slice 2).
     *
     * Refuses by default rather than returning null, because reaching here on a
     * family that filters a column would mean an operator declared a
     * RelatedKey setting the constraint cannot answer for — a bug in this
     * package, not a bad request, and a 422 would misreport it as one.
     *
     * @param  list<mixed>  $keys
     * @return list<mixed>|null the declared keys, or null when any is unknown
     */
    public function resolveRelatedKeys(array $keys): ?array
    {
        throw new LogicException(sprintf('The constraint "%s" was asked to resolve related keys, which only the relationship family can answer.', $this->name));
    }

    public function resolvedLabel(): string
    {
        if ($this->label !== null) {
            return $this->label;
        }

        // v5's own derivation (`Constraints/Concerns/HasLabel.php:27-36`,
        // v5.7.6): kebab, separators to spaces, first letter up. Deliberately
        // NOT Str::headline(), which Oriel's filters use: "created_at" reads
        // "Created at" in a Filament query builder and "Created At" through
        // headline, and standing rule 1 puts v5's reading first here.
        return Str::of($this->name)->kebab()->replace(['-', '_'], ' ')->ucfirst()->value();
    }

    /**
     * An operator's label, resolved through the package translation namespace
     * at serialization (ADR-0014). Public because Operator, a sibling value
     * object rather than a subclass, renders its own wire entry.
     */
    public function operatorLabel(string $key): string
    {
        return $this->chrome("query-builder.{$key}", ['attribute' => $this->resolvedLabel()]);
    }

    /**
     * The constraint's wire object, inside the rule builder's `constraints`
     * prop. Presentation and vocabulary only: no closure, and no column. The
     * client never learns which column a constraint filters on, which keeps the
     * schema of the underlying table out of the page source.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $wire = [
            'name' => $this->name,
            'label' => $this->resolvedLabel(),
            'operators' => array_values(array_map(
                fn (Operator $operator): array => $operator->toArray($this),
                $this->availableOperators(),
            )),
        ];

        if ($this->icon !== null) {
            $wire['icon'] = $this->icon;
        }

        return $wire;
    }

    /**
     * Applies one validated rule to the query. The column is qualified against
     * the query's own table so a rule stays unambiguous under a join, matching
     * what v5's `Operator::applyToBaseQuery()` does with `qualifyColumn()`.
     *
     * @param  Builder<covariant Model>  $query
     * @param  array<string, mixed>  $settings
     * @return Builder<covariant Model>
     */
    public function applyOperator(Builder $query, Operator $operator, array $settings, bool $inverse): Builder
    {
        return $operator->apply($query, $query->qualifyColumn($this->attribute), $settings, $inverse);
    }

    /**
     * A vocabulary enum's cases as `value => translated label`, reading each
     * case's own `labelKey()` under the query-builder translation namespace.
     *
     * ONE COPY. DateConstraint's presets and units and NumberConstraint's
     * aggregates each wrote this loop out, so the `oriel::query-builder.` prefix
     * was stated in three places and a fourth family would have restated it.
     * The parameter is a union of the three vocabularies rather than a new
     * interface: three enums sharing two members do not need a contract type to
     * satisfy level 9, and ADR-0016's anti-ceremony rule prefers no abstraction
     * where none is needed.
     *
     * @param  iterable<Aggregate|DatePreset|DateUnit>  $cases
     * @return array<string, string>
     */
    protected static function translatedOptions(iterable $cases): array
    {
        $options = [];

        foreach ($cases as $case) {
            // NOT routed through chrome(), which operatorLabel() above now is.
            // The seam is an instance method and this helper is static, serving
            // the static option builders on DateConstraint. See the note there.
            $options[$case->value] = (string) trans("oriel::query-builder.{$case->labelKey()}");
        }

        return $options;
    }
}
