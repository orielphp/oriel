<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\QueryBuilder;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;
use Oriel\Oriel\Schema\Concerns\ResolvesChrome;

/**
 * One filterable attribute a query builder offers, and the operators it can be compared with.
 *
 * A constraint is the authored half of the boundary: its `attribute()` is the only place a column
 * name comes from. A rule on the wire names a constraint and the constraint names the column, so
 * no client input reaches a column position, as in v5.
 *
 * A dotted attribute reads a column across a relationship, as in v5: `attribute('author.name')` or
 * `relationship('author', 'name')` wraps the comparison in `whereHas('author', ...)`, the
 * operator (inverse included) applying inside it. NumberConstraint reads a dotted attribute as an
 * aggregate instead, and RelationshipConstraint filters on a relation by name.
 */
abstract class Constraint
{
    use ResolvesChrome;

    protected ?string $label = null;

    protected ?string $icon = null;

    protected bool $nullable = false;

    protected string $attribute;

    /** @var Closure(Builder<covariant Model>): mixed|null */
    protected ?Closure $modifyRelationshipQueryUsing = null;

    /**
     * The author's restriction, or null for the family's whole vocabulary. Stored as names because
     * the family's operators are built late: a Select constraint's settings depend on multiple(),
     * which may come after operators().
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
     * Whether this family's name is a relationship path rather than a plain label. Only the
     * relationship family says yes, so `RelationshipConstraint::make('owner.team')` nests as v5's
     * does. Nothing in the rule tree reads a dot: a rule's `type` is an equality-compared key.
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
     * The column this constraint filters on when it differs from the name. A dotted value names a
     * column across a relationship path, the last segment being the column.
     */
    public function attribute(string $column): static
    {
        if ($column === '' || in_array('', explode('.', $column), true)) {
            throw new InvalidArgumentException(sprintf('The constraint "%s" was given the attribute "%s", which has an empty segment. Name a column, or "relation.column" to read one across a relationship.', $this->name, $column));
        }

        $this->attribute = $column;

        return $this;
    }

    /**
     * Reads `$titleAttribute` on the `$name` relation: the comparison runs inside
     * `whereHas($name, ...)`, after `$modifyQueryUsing` narrows the related query.
     *
     * @param  Closure(Builder<covariant Model>): mixed|null  $modifyQueryUsing
     */
    public function relationship(string $name, string $titleAttribute, ?Closure $modifyQueryUsing = null): static
    {
        $this->attribute("{$name}.{$titleAttribute}");
        $this->modifyRelationshipQueryUsing = $modifyQueryUsing;

        return $this;
    }

    /** Whether the attribute reads across a relationship. */
    public function queriesRelationship(): bool
    {
        return str_contains($this->attribute, '.');
    }

    /** The relationship path before the column, dots included for a nested path. */
    public function relationshipPath(): string
    {
        return Str::beforeLast($this->attribute, '.');
    }

    /** The column on the related model. */
    public function relatedColumn(): string
    {
        return Str::afterLast($this->attribute, '.');
    }

    /**
     * Narrows a related query through the author's `relationship()` closure. Builder methods
     * mutate in place, so a closure returning nothing still applies.
     *
     * @template TQuery of Builder<covariant Model>
     *
     * @param  TQuery  $query
     * @return TQuery
     */
    protected function modifyRelatedQuery(Builder $query): Builder
    {
        if ($this->modifyRelationshipQueryUsing === null) {
            return $query;
        }

        $modified = ($this->modifyRelationshipQueryUsing)($query);

        /** @var TQuery */
        return $modified instanceof Builder ? $modified : $query;
    }

    public function label(?string $label): static
    {
        $this->label = $label;

        return $this;
    }

    /**
     * An icon from the curated registry, shown beside the constraint in the picker. No default: the
     * icon registry is opt-in, and an author who registers icons can name one.
     */
    public function icon(?string $icon): static
    {
        $this->icon = $icon;

        return $this;
    }

    /**
     * Offers the shared `isFilled` operator. On a non-nullable column it is not offered, so a rule
     * naming it is refused like an undeclared operator.
     */
    public function nullable(bool $condition = true): static
    {
        $this->nullable = $condition;

        return $this;
    }

    /**
     * Restricts the operator list to the named operators, in the given order. Oriel's operators
     * have no author-facing class name, so names keep one vocabulary across PHP, the wire and the
     * URL. An unknown name throws rather than quietly yielding fewer operators.
     *
     * @param  list<string>  $names
     */
    public function operators(array $names): static
    {
        if ($names === []) {
            throw new InvalidArgumentException(sprintf('The constraint "%s" was restricted to no operators, which leaves a rule that can never be completed. Drop the call or name at least one.', $this->name));
        }

        $available = $this->restrictableOperatorNames();

        foreach ($names as $wanted) {
            if (! in_array($wanted, $available, true)) {
                throw $this->noSuchOperator($wanted, $available);
            }
        }

        $this->restrictedTo = $names;

        return $this;
    }

    /**
     * The names operators() accepts, checked at the call. A constraint whose set depends on setters
     * that may come later names every operator it could offer.
     *
     * @return list<string>
     */
    protected function restrictableOperatorNames(): array
    {
        return array_keys($this->buildOperators());
    }

    /** @param  list<string>  $offered */
    private function noSuchOperator(string $name, array $offered): InvalidArgumentException
    {
        return new InvalidArgumentException(sprintf('The constraint "%s" has no operator "%s". It offers: %s.', $this->name, $name, implode(', ', $offered)));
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
     * The operators this constraint offers. `isFilled` rides only a nullable constraint, filtered
     * here because nullable() may come after operators().
     *
     * @return array<string, Operator>
     */
    public function availableOperators(): array
    {
        $operators = $this->buildOperators();

        if ($this->restrictedTo !== null) {
            $restricted = [];

            foreach ($this->restrictedTo as $name) {
                $restricted[$name] = $operators[$name] ?? throw $this->noSuchOperator($name, array_keys($operators));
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
     * The operator vocabulary before the nullable filter, built fresh each call so a restriction
     * never mutates the family's definition.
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
     * The family's reading of "filled". Only text overrides it; see SharedOperators::isFilled().
     */
    protected function isFilledOperator(): Operator
    {
        return SharedOperators::isFilled();
    }

    /**
     * The family's own operators, in registration order, as in v5. buildOperators() appends
     * `isFilled`, which must not appear here.
     *
     * @return list<Operator>
     */
    abstract protected function defaultOperators(): array;

    /**
     * The option values this constraint declares, against which the boundary checks an Option
     * setting. Empty on every family but Select.
     *
     * Not named `getOptions()`: `options()` is SelectConstraint's setter, and a getter of the same
     * name cannot coexist with it.
     *
     * @return list<mixed>
     */
    public function optionWhitelist(): array
    {
        return [];
    }

    /**
     * Whether this constraint's vocabulary includes the time-precision members, which widens the
     * preset and unit lists a submitted setting may name. Defaults to false rather than refusing:
     * a column constraint genuinely has no time component, whereas `resolveRelatedKeys()` refuses
     * because such a constraint cannot answer for a related key at all.
     */
    public function hasTime(): bool
    {
        return false;
    }

    /**
     * Whether this constraint needs the table's model before it can serialize or parse: the
     * relationship family always, and a number constraint with a relationship-qualified attribute.
     * `HasFilters::prepareFilters()` binds them before anything touches a filter, and refuses
     * loudly on a records() table, where there is no model.
     */
    public function needsModel(): bool
    {
        return $this->queriesRelationship();
    }

    /**
     * Binds the table's model, walking a relationship attribute's path and refusing the first
     * segment that is not a relation, by name, while the page is built. A no-op on a plain column.
     *
     * @param  Model  $model  the table's own model
     */
    public function bindModel(Model $model): void
    {
        if (! $this->queriesRelationship()) {
            return;
        }

        $record = $model;

        foreach (explode('.', $this->relationshipPath()) as $segment) {
            if (! $record->isRelation($segment)) {
                throw new InvalidArgumentException(sprintf('The constraint "%s" reads "%s" across "%s" on %s, which is not a relationship there.', $this->name, $this->attribute, $segment, $record::class));
            }

            /** @var Relation<covariant Model, covariant Model, mixed> $relation */
            $relation = $record->{$segment}();
            $record = $relation->getRelated();
        }
    }

    /**
     * Resolves submitted related-record keys against the constraint's own scoped relationship
     * query, returning them when all exist and null when any does not.
     *
     * Refuses by default rather than returning null: reaching here on a column family would mean
     * an operator declared a RelatedKey setting the constraint cannot answer for, a bug in this
     * package that a 422 would misreport as a bad request.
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

        // Kebab, separators to spaces, first letter up, as in v5. Not Str::headline(), which the
        // filters use: "created_at" reads "Created at" here and "Created At" through headline.
        return Str::of($this->name)->kebab()->replace(['-', '_'], ' ')->ucfirst()->value();
    }

    /**
     * An operator's label, resolved through the package translations at serialization. Public
     * because Operator, a sibling value object, renders its own wire entry.
     */
    public function operatorLabel(string $key): string
    {
        return $this->chrome("query-builder.{$key}", ['attribute' => $this->resolvedLabel()]);
    }

    /**
     * The constraint's wire object, inside the rule builder's `constraints` prop: presentation and
     * vocabulary only, no closure and no column. The client never learns which column a constraint
     * filters on, which keeps the table's schema out of the page source.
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
     * Applies one validated rule to the query. The column is qualified against the query's table so
     * a rule stays unambiguous under a join, as v5 does. A relationship attribute applies inside
     * `whereHas()`, qualified against the related table, the inverse included, as in v5: "author
     * name does not contain ada" matches a record with an author whose name lacks it, never one
     * with no author.
     *
     * @param  Builder<covariant Model>  $query
     * @param  array<string, mixed>  $settings
     * @return Builder<covariant Model>
     */
    public function applyOperator(Builder $query, Operator $operator, array $settings, bool $inverse): Builder
    {
        if (! $this->queriesRelationship()) {
            return $operator->apply($query, $query->qualifyColumn($this->attribute), $settings, $inverse);
        }

        return $query->whereHas($this->relationshipPath(), function (Builder $related) use ($operator, $settings, $inverse): void {
            $related = $this->modifyRelatedQuery($related);

            $operator->apply($related, $related->qualifyColumn($this->relatedColumn()), $settings, $inverse);
        });
    }

    /**
     * A vocabulary enum's cases as `value => translated label`, reading each case's `labelKey()`
     * under the query-builder translations. Shared by DateConstraint's presets and units and
     * NumberConstraint's aggregates; the parameter is a union of the three rather than a new
     * interface, since three enums sharing two members need no contract type.
     *
     * @param  iterable<Aggregate|DatePreset|DateUnit>  $cases
     * @return array<string, string>
     */
    protected static function translatedOptions(iterable $cases): array
    {
        $options = [];

        foreach ($cases as $case) {
            $options[$case->value] = static::chrome("query-builder.{$case->labelKey()}");
        }

        return $options;
    }
}
