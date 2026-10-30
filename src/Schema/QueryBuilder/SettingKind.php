<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\QueryBuilder;

/**
 * The value contract of one operator setting: the server's reading of it, declared beside the
 * control so a setting cannot grow a widget without a validator. The boundary refuses anything
 * that does not coerce, so every kind has exactly one accepted input shape.
 *
 * Failing closed to null would drop the rule and widen the result set, so a value that does not
 * coerce is refused instead.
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
     * the constraint.
     */
    case Option;

    /** The multiple() form of Option: every member checked against the same list. */
    case OptionList;

    /**
     * A related-record count, a whole number of at least one: v5's declared minimum, which v5 never
     * enforces. A tampered `-1` or `0` would otherwise reach `has()`.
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
     * query, as the attach picker resolves candidates through the relation. Without the check a
     * client could probe the related table's key space by reading row counts.
     */
    case RelatedKey;

    /**
     * The multiple() form of RelatedKey: every member resolved through the same scoped query in
     * one round trip.
     */
    case RelatedKeyList;

    /**
     * A named relative-date preset (`past_month`, `today` and so on) from `DatePreset`. Membership
     * is checked against the owning constraint's vocabulary, not the whole enum: `past_hour` is not
     * offered without `time()`, and a rule naming it there is refused like an undeclared Option.
     */
    case DatePresetKind;

    /**
     * The tense of the custom tense, value and unit group: `past` or `future`. Not an enum: the
     * membership check is the whole contract.
     */
    case Tense;

    /**
     * The unit of the same group, from `DateUnit`, checked against the constraint's `hasTime()` as
     * DatePresetKind is: a time unit is not offered without `time()`.
     */
    case DateUnitKind;

    /**
     * The `date` setting under `time()`: its control becomes a datetime picker and the accepted
     * shape widens from `Y-m-d` to `Y-m-d H:i:s`. A separate kind rather than a flag on Date,
     * because a Setting carries exactly one kind and the two shapes are exclusive per operator.
     */
    case DateTime;
}
