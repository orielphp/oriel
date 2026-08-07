<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\QueryBuilder;

use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Support\OptionList;

/**
 * A column with a known set of values, and v5's single `is` operator over it
 * (`Constraints/SelectConstraint.php:40-51`, v5.7.6). Under `multiple()` the
 * setting becomes a list and the comparison becomes `whereIn`, which is v5's
 * shape too (`SelectConstraint/Operators/IsOperator.php:102-121`).
 *
 * THIS IS THE ONE PLACE THE BOUNDARY GOES PAST v5. v5's `IsOperator` passes the
 * submitted value straight into `whereIn`/`where` with no membership check, so
 * a tampered payload can ask about a value the author never offered. Nothing
 * leaks (the column is still the authored one and the value is still bound),
 * but it lets a client probe for values outside the declared vocabulary. Oriel
 * checks membership against the declared options, which is the ADR-0033 D2
 * precedent applied one level out: an editable SelectColumn already validates
 * an incoming value against `OptionList::values()`, and a constraint's options
 * are the same kind of author-declared whitelist.
 *
 * v5's async option surface on this constraint (`getSearchResultsUsing()`,
 * `getOptionLabelUsing()`, `getOptionLabelsUsing()`, `searchable()`,
 * `optionsLimit()`, `native()`) is filed with the relationship slice: it rides
 * the ADR-0031 optionsUrl contract, and a set that is not fully known at
 * serialization cannot carry the membership check above, which makes it a
 * decision rather than a port.
 */
final class SelectConstraint extends Constraint
{
    /** @var array<array-key, mixed> */
    private array $options = [];

    private bool $multiple = false;

    /**
     * The declared vocabulary, in the ADR-0006 shapes every choice field takes:
     * a value-to-label map, explicit pairs, or a plain scalar list.
     *
     * Not a Closure, deliberately. Every other Oriel options() accepts one and
     * resolves it at serialization; here the resolved values are also the
     * boundary's whitelist, which is read on a REQUEST that may carry no
     * serialization pass at all (a bulk resolution, an in-memory match). One
     * shape that is always available beats two that agree only sometimes.
     *
     * @param  array<array-key, mixed>  $options
     */
    public function options(array $options): static
    {
        if ($options === []) {
            throw new InvalidArgumentException(sprintf('The select constraint "%s" was given no options, which leaves a rule that can never be completed.', $this->name()));
        }

        $this->options = $options;

        return $this;
    }

    /**
     * Array state: the rule holds a list of values and compiles to `whereIn`.
     */
    public function multiple(bool $condition = true): static
    {
        $this->multiple = $condition;

        return $this;
    }

    public function isMultiple(): bool
    {
        return $this->multiple;
    }

    public function optionWhitelist(): array
    {
        return OptionList::values($this->options);
    }

    /**
     * @return array<array-key, mixed>
     */
    public function declaredOptions(): array
    {
        return $this->options;
    }

    protected function defaultOperators(): array
    {
        $multiple = $this->multiple;
        $name = $multiple ? 'values' : 'value';

        return [
            Operator::make(
                'is',
                'select.is.label',
                'select.is.inverse_label',
                [Setting::make(
                    $name,
                    $multiple ? SettingKind::OptionList : SettingKind::Option,
                    static function (Constraint $constraint) use ($multiple, $name): Select {
                        assert($constraint instanceof self);

                        $select = Select::make($name)->options($constraint->declaredOptions())->required();

                        return $multiple ? $select->multiple() : $select;
                    },
                )],
                static function (Builder $query, string $column, array $settings, bool $inverse) use ($multiple, $name): Builder {
                    $value = $settings[$name];

                    if (! $multiple) {
                        return $inverse ? $query->whereNot($column, $value) : $query->where($column, $value);
                    }

                    assert(is_array($value));

                    return $inverse ? $query->whereNotIn($column, $value) : $query->whereIn($column, $value);
                },
            ),
        ];
    }

    /**
     * A select constraint with no options is author misuse the serializer must
     * catch as well as options() does: multiple() and operators() may be
     * declared in either order, and a constraint reaching the wire with an
     * empty vocabulary renders an unusable rule.
     */
    public function toArray(): array
    {
        if ($this->options === []) {
            throw new InvalidArgumentException(sprintf('The select constraint "%s" declares no options. Call options([...]).', $this->name()));
        }

        return parent::toArray();
    }
}
