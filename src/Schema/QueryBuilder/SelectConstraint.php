<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\QueryBuilder;

use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Support\OptionList;

/**
 * A column with a known set of values, and v5's single `is` operator over it. Under `multiple()`
 * the setting becomes a list and the comparison `whereIn`, as in v5.
 *
 * The one place the boundary goes past v5: v5's `IsOperator` passes the submitted value into
 * `whereIn` or `where` with no membership check, so a tampered payload can probe for values
 * outside the declared vocabulary. Nothing leaks (the column is authored and the value bound), but
 * Oriel checks membership against the declared options, as an editable SelectColumn validates
 * against `OptionList::values()`.
 *
 * v5's async option surface on this constraint (`getSearchResultsUsing()`, `searchable()`,
 * `optionsLimit()` and the rest) is not offered: a set not fully known at serialization cannot
 * carry the membership check.
 */
final class SelectConstraint extends Constraint
{
    /** @var array<array-key, mixed> */
    private array $options = [];

    private bool $multiple = false;

    /**
     * The declared vocabulary, in the shapes every choice field takes: a value-to-label map,
     * explicit pairs, or a plain scalar list.
     *
     * Not a Closure, deliberately: the resolved values are also the boundary's whitelist, read on
     * requests that may have no serialization pass (a bulk resolution, an in-memory match).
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

    /** Array state: the rule holds a list of values and compiles to `whereIn`. */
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
     * A select constraint with no options is refused at serialization too, since multiple() and
     * operators() may come in either order, and an empty vocabulary renders an unusable rule.
     */
    public function toArray(): array
    {
        if ($this->options === []) {
            throw new InvalidArgumentException(sprintf('The select constraint "%s" declares no options. Call options([...]).', $this->name()));
        }

        return parent::toArray();
    }
}
