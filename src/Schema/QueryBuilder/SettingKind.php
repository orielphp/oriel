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

    /**
     * A related-record count. A whole number of at least one, which is v5's own
     * declared minimum for the control (`RelationshipConstraint/Operators/
     * HasMinOperator.php:44-52`, `->numeric()->required()->minValue(1)`,
     * v5.7.6) and one v5 never enforces at compile time: its
     * `getNumericSetting()` accepts any numeric string, so a tampered `count`
     * of `-1` or `0` reaches `has()` unchallenged. Enforced here.
     */
    case Count;

    /**
     * Which aggregate a relationship-qualified number rule compares. Drawn from
     * a fixed vocabulary rather than from the constraint, because unlike Option
     * it is the same five members on every constraint that offers it.
     */
    case Aggregate;

    /**
     * A KEY of a related record, and the one kind whose validity is a question
     * about the DATABASE rather than about the request (ADR-0054 D2, extended).
     *
     * The key is a claim like any other value on the wire. It is checked for
     * existence through the constraint's OWN authored, scoped relationship
     * query, which is the ADR-0047 posture: the attach picker already resolves
     * candidates by a subquery over the relation itself rather than trusting a
     * submitted id. v5 checks nothing here — `IsRelatedToOperator::apply()`
     * passes the value straight into `whereKey()` after a shape-only filter
     * (`IsRelatedToOperator.php:183-221`, v5.7.6) — so a client can probe the
     * related table's key space by reading row counts, which is point 4 of the
     * trust statement one level out.
     */
    case RelatedKey;

    /**
     * The multiple() form of RelatedKey: a list of keys, every member resolved
     * through the same scoped query, in ONE round trip rather than one per key.
     */
    case RelatedKeyList;

    /**
     * A NAMED relative-date preset (`past_month`, `today`, and so on) from
     * `DatePreset`, the vocabulary v5 offers through a `Select('preset')`
     * inside its relative mode
     * (`DateConstraint/Operators/IsAfterOperator.php:95-101`, v5.7.6).
     * Membership is checked against the OWNING constraint's own vocabulary,
     * not the enum's whole case list: `past_hour` is a valid DatePreset
     * member but not one a constraint without `time()` ever offers, and a
     * rule naming it there is refused exactly as an undeclared Option would
     * be.
     */
    case DatePresetKind;

    /**
     * The tense half of v5's fused tense/value/unit "custom" group
     * (`DateConstraint/Operators/IsAfterOperator.php:104-112`, v5.7.6): `past`
     * or `future`, nothing else. Not promoted to an enum of its own — the
     * boundary's membership check is the whole of its contract, and a second
     * type for a two-member vocabulary is weight this kind already carries.
     */
    case Tense;

    /**
     * The unit half of the same fused group, drawn from `DateUnit`
     * (`DateConstraint/DateUnit.php`, v5.7.6). Membership is checked against
     * the owning constraint's `hasTime()` the same way DatePresetKind is: a
     * time unit (second/minute/hour) is a valid DateUnit member but not one a
     * constraint without `time()` offers.
     */
    case DateUnitKind;

    /**
     * v5's `time()` switch on DateConstraint's absolute setting
     * (`Constraints/DateConstraint.php:20-32`, v5.7.6): once a date
     * constraint carries time, its `date` setting's control becomes a
     * datetime picker and the accepted shape widens from `Y-m-d` to
     * `Y-m-d H:i:s`. A separate kind rather than a flag on Date, because the
     * two shapes are mutually exclusive per operator instance and a Setting
     * carries exactly one kind.
     */
    case DateTime;
}
