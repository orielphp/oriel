<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\QueryBuilder;

/**
 * The value contract of one operator setting: the server's reading of it, declared beside the
 * control so a setting cannot grow a widget without a validator. The boundary refuses anything
 * that does not coerce, so every kind has exactly one accepted input shape.
 *
 * v5's operators read settings through `getStringSetting()`, `getNumericSetting()` and
 * `getDateSetting()`, which fail closed to null; failing closed drops the rule and widens the
 * result set, so Oriel refuses instead.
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
     * A value from the constraint's declared option list: the one kind whose validity depends on
     * the constraint, and where Oriel goes past v5, whose `IsOperator` passes a submitted value
     * into `whereIn` unchecked.
     */
    case Option;

    /** The multiple() form of Option: every member checked against the same list. */
    case OptionList;

    /**
     * A related-record count, a whole number of at least one: v5's declared minimum
     * (`->numeric()->required()->minValue(1)`), which its `getNumericSetting()` never enforces, so
     * a tampered `-1` or `0` reaches `has()` there. Enforced here.
     */
    case Count;

    /**
     * Which aggregate a relationship-qualified number rule compares, from a fixed vocabulary
     * rather than the constraint, since it is the same five members everywhere.
     */
    case Aggregate;

    /**
     * A key of a related record, the one kind whose validity is a question about the database. The
     * key is a claim, checked for existence through the constraint's own scoped relationship
     * query, as the attach picker resolves candidates through the relation. v5 passes the value
     * into `whereKey()` after a shape-only filter, so a client can probe the related table's key
     * space by reading row counts.
     */
    case RelatedKey;

    /**
     * The multiple() form of RelatedKey: every member resolved through the same scoped query in
     * one round trip.
     */
    case RelatedKeyList;

    /**
     * A named relative-date preset (`past_month`, `today` and so on) from `DatePreset`, v5's
     * preset select. Membership is checked against the owning constraint's vocabulary, not the
     * whole enum: `past_hour` is not offered without `time()`, and a rule naming it there is
     * refused like an undeclared Option.
     */
    case DatePresetKind;

    /**
     * The tense of v5's custom tense, value and unit group: `past` or `future`. Not an enum: the
     * membership check is the whole contract.
     */
    case Tense;

    /**
     * The unit of the same group, from `DateUnit`, checked against the constraint's `hasTime()` as
     * DatePresetKind is: a time unit is not offered without `time()`.
     */
    case DateUnitKind;

    /**
     * The `date` setting under v5's `time()`: its control becomes a datetime picker and the
     * accepted shape widens from `Y-m-d` to `Y-m-d H:i:s`. A separate kind rather than a flag on
     * Date, because a Setting carries exactly one kind and the two shapes are exclusive per
     * operator.
     */
    case DateTime;
}
