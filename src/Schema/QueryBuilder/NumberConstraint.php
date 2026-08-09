<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\QueryBuilder;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;

/**
 * A numeric column and the three comparisons v5 offers (ADR-0054 D1), in v5's
 * registration order: is minimum, is maximum, equals
 * (`Constraints/NumberConstraint.php:25-38`, v5.7.6).
 *
 * The names read oddly and are v5's: `isMin` is `>=` and inverts to `<`,
 * `isMax` is `<=` and inverts to `>`. Kept under standing rule 1.
 *
 * RELATIONSHIP AGGREGATES (ADR-0054 slice 2). A DOTTED attribute makes this
 * constraint ask about related rows instead of its own: `attribute('tasks.estimate')`
 * reads the `estimate` column of the `tasks` relation, and every comparison
 * grows an `aggregate` setting saying HOW to read them. This is the one family
 * whose attribute may carry a dot, and the dot means what it means in v5.
 *
 * NESTED PATHS ARE REFUSED, at bind time and by name. v5 accepts one here and
 * dies on it: `applyAggregateComparison()` resolves the relation with
 * `$query->getModel()->{$relationshipName}()` (v5.7.6), so a path of
 * `owner.team` becomes a call to a method literally named `owner.team` and
 * raises "Call to undefined method". A one-segment restriction stated up front
 * is the same capability with the failure moved to where an author can read it.
 *
 * Two v5 methods are NOT reproduced because they are INERT there, re-verified
 * at v5.7.6 by grepping the whole monorepo (five hits, all inside
 * `NumberConstraint.php` itself): `reportAggregateAlias()` is the only writer of
 * `$existingAggregateAliases` and nothing calls it, so
 * `isExistingAggregateAlias()` always returns false. The alias bookkeeping is
 * vestigial in a compiler that never names its sub-select at all.
 */
final class NumberConstraint extends Constraint
{
    private bool $integer = false;

    /** @var Relation<covariant Model, covariant Model, mixed>|null */
    private ?Relation $relation = null;

    /**
     * Constrains the value to whole numbers, Filament v5's `integer()`. It
     * tightens the BOUNDARY as well as the control: a fractional value in an
     * integer constraint's rule is refused, not rounded.
     */
    public function integer(bool $condition = true): static
    {
        $this->integer = $condition;

        return $this;
    }

    public function isInteger(): bool
    {
        return $this->integer;
    }

    /**
     * Accepts v5's dotted `relation.column`, which the base class refuses for
     * every other family. One segment of relation only; see the class note.
     */
    public function attribute(string $column): static
    {
        if ($column === '') {
            throw new InvalidArgumentException(sprintf('The constraint "%s" was given an empty attribute.', $this->name()));
        }

        if (substr_count($column, '.') > 1) {
            throw new InvalidArgumentException(sprintf('The number constraint "%s" was given the attribute "%s", which nests %d relationships deep. An aggregate compiles to one correlated sub-select, so it reads a column on ONE relation: name it "relation.column".', $this->name(), $column, substr_count($column, '.')));
        }

        $this->attribute = $column;

        return $this;
    }

    public function aggregatesRelationship(): bool
    {
        return str_contains($this->attributeName(), '.');
    }

    public function relationshipPath(): string
    {
        return Str::beforeLast($this->attributeName(), '.');
    }

    public function aggregatedColumn(): string
    {
        return Str::afterLast($this->attributeName(), '.');
    }

    public function needsModel(): bool
    {
        return $this->aggregatesRelationship();
    }

    /**
     * Refuses an unknown relation AND an unsupported relation TYPE while the
     * page is being built, naming both (the ADR-0037 refusal style). v5 defers
     * the second to query time, where it surfaces as a `LogicException` thrown
     * out of a compiler on a reader's click
     * (`CanAggregateRelationships.php:108`, v5.7.6).
     */
    public function bindModel(Model $model): void
    {
        if (! $this->aggregatesRelationship()) {
            return;
        }

        $name = $this->relationshipPath();

        if (! $model->isRelation($name)) {
            throw new InvalidArgumentException(sprintf('The number constraint "%s" aggregates "%s" on %s, which is not a relationship there.', $this->name(), $name, $model::class));
        }

        /** @var Relation<covariant Model, covariant Model, mixed> $relation */
        $relation = $model->{$name}();

        if (! RelationshipAggregation::supports($relation)) {
            throw new InvalidArgumentException(sprintf('The number constraint "%s" aggregates "%s" on %s, which is a %s. An aggregate sub-select is only correlated for has-one/has-many and belongs-to-many relations.', $this->name(), $name, $model::class, class_basename($relation)));
        }

        $this->relation = $relation;
    }

    public function aggregation(): RelationshipAggregation
    {
        if (! $this->relation instanceof Relation) {
            throw new LogicException(sprintf('The number constraint "%s" aggregates a relationship but was used before it was bound to a model.', $this->name()));
        }

        return RelationshipAggregation::make($this->relation, $this->aggregatedColumn());
    }

    /**
     * A relationship-qualified rule hands its operator the bare COLUMN, because
     * the column belongs to the RELATED table and can only be qualified inside
     * the sub-query the operator opens. A plain one keeps the base behaviour
     * and receives the column qualified against the table it filters.
     */
    public function applyOperator(Builder $query, Operator $operator, array $settings, bool $inverse): Builder
    {
        return $this->aggregatesRelationship()
            ? $operator->apply($query, $this->aggregatedColumn(), $settings, $inverse)
            : parent::applyOperator($query, $operator, $settings, $inverse);
    }

    protected function defaultOperators(): array
    {
        return [
            $this->compare('isMin', 'number.is_min.label', 'number.is_min.inverse_label', '>=', '<'),
            $this->compare('isMax', 'number.is_max.label', 'number.is_max.inverse_label', '<=', '>'),
            $this->compare('equals', 'number.equals.label', 'number.equals.inverse_label', '=', '!='),
        ];
    }

    /**
     * An instance method rather than a static helper because the setting's KIND
     * depends on integer(), which the author may call after construction, and
     * because the settings LIST depends on whether the attribute is
     * relationship-qualified. The vocabulary is built late
     * (Constraint::availableOperators()) precisely so this reads settled values.
     */
    private function compare(string $name, string $labelKey, string $inverseLabelKey, string $direct, string $inverted): Operator
    {
        $integer = $this->integer;
        $constraint = $this;

        $settings = [Setting::make(
            'number',
            $integer ? SettingKind::Integer : SettingKind::Number,
            static fn (Constraint $constraint): TextInput => TextInput::make('number')
                ->placeholder($integer ? '0' : '0.00')
                ->required(),
        )];

        if ($this->aggregatesRelationship()) {
            $settings[] = Setting::make(
                'aggregate',
                SettingKind::Aggregate,
                static fn (Constraint $constraint): Select => Select::make('aggregate')
                    ->options(self::aggregateOptions())
                    ->required(),
            );
        }

        return Operator::make(
            $name,
            $labelKey,
            $inverseLabelKey,
            $settings,
            static function (Builder $query, string $target, array $settings, bool $inverse) use ($constraint, $direct, $inverted): Builder {
                $number = $settings['number'];
                assert(is_int($number) || is_float($number));

                $comparison = $inverse ? $inverted : $direct;

                if (! $constraint->aggregatesRelationship()) {
                    return $query->where($target, $comparison, $number);
                }

                $aggregate = $settings['aggregate'];
                assert($aggregate instanceof Aggregate);

                // v5's blank aggregate, named: at least one related row
                // satisfies the comparison, which is a `whereHas` over the
                // related column rather than a sub-select over all of them.
                if ($aggregate === Aggregate::Any) {
                    return $query->whereHas(
                        $constraint->relationshipPath(),
                        static function (Builder $related) use ($target, $comparison, $number): void {
                            $related->where($related->qualifyColumn($target), $comparison, $number);
                        },
                    );
                }

                return $query->where($constraint->aggregation()->expression($aggregate), $comparison, $number);
            },
        );
    }

    /**
     * @return array<string, string>
     */
    private static function aggregateOptions(): array
    {
        $options = [];

        foreach (Aggregate::vocabulary() as $aggregate) {
            $options[$aggregate->value] = (string) trans("oriel::query-builder.{$aggregate->labelKey()}");
        }

        return $options;
    }
}
