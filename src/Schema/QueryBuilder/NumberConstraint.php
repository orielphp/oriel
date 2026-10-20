<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\QueryBuilder;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use InvalidArgumentException;
use LogicException;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;

/**
 * A numeric column and v5's three comparisons in v5's order: is minimum, is maximum, equals. The
 * names are v5's: `isMin` is `>=` and inverts to `<`, `isMax` is `<=` and inverts to `>`.
 *
 * A dotted attribute makes this constraint ask about related rows: `attribute('tasks.estimate')`
 * reads the `estimate` column of the `tasks` relation, and every comparison grows an `aggregate`
 * setting saying how to read them. This is the one family whose attribute may carry a dot.
 *
 * Nested paths are refused at bind time by name. v5 accepts one and dies: it calls
 * `$query->getModel()->{$relationshipName}()`, so `owner.team` becomes a call to a method
 * literally named `owner.team`.
 *
 * v5's `reportAggregateAlias()` and `isExistingAggregateAlias()` are inert there (nothing calls
 * the writer, so the reader always returns false), so they are not reproduced.
 */
final class NumberConstraint extends Constraint
{
    private bool $integer = false;

    /** @var Relation<covariant Model, covariant Model, mixed>|null */
    private ?Relation $relation = null;

    /**
     * Constrains the value to whole numbers, v5's `integer()`. It tightens the boundary as well as
     * the control: a fractional value is refused, not rounded.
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
     * Accepts v5's dotted `relation.column`, which the base refuses for every other family. One
     * relation segment only; see the class docblock.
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
        return $this->queriesRelationship();
    }

    public function aggregatedColumn(): string
    {
        return $this->relatedColumn();
    }

    /**
     * Refuses an unknown relation and an unsupported relation type while the page is built, naming
     * both. v5 defers the second to query time, where it surfaces as a `LogicException` on a
     * reader's click.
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

        return RelationshipAggregation::make($this->relation, $this->aggregatedColumn(), $this->modifyRelatedQuery(...));
    }

    /**
     * A relationship-qualified rule hands its operator the bare column, because it belongs to the
     * related table and can only be qualified inside the sub-query the operator opens. A plain one
     * receives the column qualified against the table it filters.
     */
    public function applyOperator(Builder $query, Operator $operator, array $settings, bool $inverse): Builder
    {
        return $this->aggregatesRelationship()
            ? $operator->apply($query, $this->aggregatedColumn(), $settings, $inverse)
            : parent::applyOperator($query, $operator, $settings, $inverse);
    }

    /**
     * The author's `relationship()` closure applied to a related query. Public because the
     * operator closures that call it are static.
     *
     * @param  Builder<covariant Model>  $related
     * @return Builder<covariant Model>
     */
    public function scopeRelated(Builder $related): Builder
    {
        return $this->modifyRelatedQuery($related);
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
     * An instance method because the setting's kind depends on integer(), which may come after
     * construction, and the settings list on whether the attribute is relationship-qualified. The
     * vocabulary is built late (Constraint::availableOperators()) so this reads settled values.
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

                // v5's blank aggregate, named: at least one related row satisfies the comparison,
                // a `whereHas` over the related column rather than a sub-select over all of them.
                if ($aggregate === Aggregate::Any) {
                    return $query->whereHas(
                        $constraint->relationshipPath(),
                        static function (Builder $related) use ($constraint, $target, $comparison, $number): void {
                            $constraint->scopeRelated($related)->where($related->qualifyColumn($target), $comparison, $number);
                        },
                    );
                }

                return $constraint->aggregation()->compare($query, $aggregate, $comparison, $number);
            },
        );
    }

    /**
     * @return array<string, string>
     */
    private static function aggregateOptions(): array
    {
        return self::translatedOptions(Aggregate::vocabulary());
    }
}
