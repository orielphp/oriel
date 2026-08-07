<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\QueryBuilder;

/**
 * The value contract of one operator setting (ADR-0054 D2).
 *
 * A kind is the SERVER's reading of a setting, not the client's control: the
 * control is the Component the Setting's node factory returns, and the two are
 * declared together so a setting cannot grow a widget without growing a
 * validator. The boundary reads a rule's settings through these and refuses
 * anything that does not coerce, which is why every kind has exactly one
 * accepted input shape rather than a tolerant one.
 *
 * Filament v5 has no equivalent: its operators read settings through
 * `getStringSetting()` / `getNumericSetting()` / `getDateSetting()`
 * (`packages/query-builder/src/Constraints/Operators/Operator.php:220-260`,
 * v5.7.6), which fail CLOSED to null and leave the operator to guard. Failing
 * closed drops the rule, which widens the result set; Oriel refuses instead.
 */
enum SettingKind
{
    case Text;
    case Number;
    case Integer;
    case Date;
    case Month;
    case Year;

    /**
     * A value drawn from the constraint's own declared option list. The only
     * kind whose validity depends on the constraint rather than on the shape of
     * the value, and the one place Oriel goes past v5: v5's `IsOperator` passes
     * a submitted value straight into `whereIn` with no membership check
     * (`SelectConstraint/Operators/IsOperator.php:102-121`, v5.7.6).
     */
    case Option;

    /**
     * The multiple() form of Option: a list of declared option values, every
     * member checked against the same list.
     */
    case OptionList;
}
