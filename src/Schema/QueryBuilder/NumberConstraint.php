<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\QueryBuilder;

use Illuminate\Database\Eloquent\Builder;
use Oriel\Oriel\Schema\Components\Fields\TextInput;

/**
 * A numeric column and the three comparisons v5 offers (ADR-0054 D1), in v5's
 * registration order: is minimum, is maximum, equals
 * (`Constraints/NumberConstraint.php:25-38`, v5.7.6).
 *
 * The names read oddly and are v5's: `isMin` is `>=` and inverts to `<`,
 * `isMax` is `<=` and inverts to `>`. Kept under standing rule 1.
 *
 * v5's relationship AGGREGATE half (`CanAggregateRelationships`, which adds an
 * `aggregate` select and compiles a correlated sum/avg/max/min subquery) is NOT
 * in this slice: it only means anything on a relationship-qualified attribute,
 * which the relationship family owns. Filed with it.
 *
 * Two v5 methods are NOT reproduced because they are INERT there, verified at
 * v5.7.6 by grepping the whole monorepo: `reportAggregateAlias()` is the only
 * writer of `$existingAggregateAliases` and nothing calls it, so
 * `isExistingAggregateAlias()` always returns false.
 */
final class NumberConstraint extends Constraint
{
    private bool $integer = false;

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
     * depends on integer(), which the author may call after construction. The
     * vocabulary is built late (Constraint::availableOperators()) precisely so
     * this reads the settled value.
     */
    private function compare(string $name, string $labelKey, string $inverseLabelKey, string $direct, string $inverted): Operator
    {
        $integer = $this->integer;

        return Operator::make(
            $name,
            $labelKey,
            $inverseLabelKey,
            [Setting::make(
                'number',
                $integer ? SettingKind::Integer : SettingKind::Number,
                static fn (Constraint $constraint): TextInput => TextInput::make('number')
                    ->placeholder($integer ? '0' : '0.00')
                    ->required(),
            )],
            static function (Builder $query, string $column, array $settings, bool $inverse) use ($direct, $inverted): Builder {
                $number = $settings['number'];
                assert(is_int($number) || is_float($number));

                return $query->where($column, $inverse ? $inverted : $direct, $number);
            },
        );
    }
}
