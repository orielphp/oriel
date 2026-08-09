<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\QueryBuilder;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * THE BOUNDARY (ADR-0054 D2). A client's rule tree becomes a query here and
 * nowhere else.
 *
 * THE TRUST STATEMENT. The tree on the wire is a CLAIM, not an instruction.
 * Before any part of it reaches a query, the whole tree is validated against
 * the AUTHORED constraint set: every rule's `type` must name a declared
 * constraint, its `operator` must name an operator that constraint offers, its
 * `settings` keys must be exactly the ones that operator declares, and every
 * value must satisfy that setting's kind. The shape is checked at every level
 * before it is walked: a list where a list belongs, an array where an array
 * belongs, no key the shape does not define. Depth and leaf count are bounded
 * BEFORE recursion, not after.
 *
 * A tree that fails any of these is REFUSED WHOLE. Not trimmed, not partially
 * applied: `InvalidRuleTree` is thrown and no rule from that tree touches the
 * query. This is the decision the record turns on, and the reason is that a
 * dropped rule makes the result set LARGER. Silently discarding one condition
 * from an AND-list returns rows the request asked to exclude, which is a
 * data-exposure shape rather than a cosmetic one, and it is invisible to the
 * caller precisely when it matters most.
 *
 * WHAT v5 TRUSTS THAT ORIEL DOES NOT, verified at v5.7.6:
 *
 *  - An unrecognized constraint or operator is SILENTLY SKIPPED in both of v5's
 *    compilers (`Models/Scopes/QueryBuilderScope.php:115-131` and
 *    `Tables/Filters/QueryBuilder.php`, each `if (! $constraint) { return; }`).
 *    That is the widening above, and it is the one behaviour this record
 *    deliberately does not reproduce.
 *  - The tree's SHAPE is read unguarded. `$rule['type']`, `$rule['data']['groups']`,
 *    `$orGroup['rules']` and `$rule['data'][OPERATOR_SELECT_NAME]` all resolve
 *    with no `??` in both compilers, while the sibling traversals in the same
 *    files (`rulesExceedLimits()`, `countTreeRules()`) DO guard them. Oriel
 *    validates shape before traversal everywhere.
 *  - Depth and count are UNBOUNDED BY DEFAULT. v5's `exceedsRuleLimits()` opens
 *    with `if (($maxRules === null) && ($maxNestingDepth === null)) return false;`
 *    and both default to null, so the DoS guard its own `Security:` comment
 *    describes is off until an author turns it on. Oriel's bounds are on by
 *    default and an author raises them deliberately.
 *  - A select value's MEMBERSHIP is unchecked (`SelectConstraint/Operators/IsOperator.php:102-121`).
 *    Oriel checks it against the declared options, on the ADR-0033 D2 precedent.
 *
 * All of that is defensible where v5 stands: its tree is Livewire component
 * state behind an authenticated session. Oriel's arrives in a query string. The
 * code is similar and the threat model is not, which is the whole reason this
 * boundary is written out rather than ported.
 *
 * The column is the one thing the tree never supplies. A rule names a
 * CONSTRAINT and the constraint names the column, so no client string ever
 * reaches a column position. That much Oriel takes from v5 unchanged, and it is
 * the same discipline ADR-0011 D3 already applies to sort and search.
 */
final readonly class RuleTree
{
    public const string OR_TYPE = 'or';

    /**
     * Bounds a tree carries when its author names none. v5 leaves both off; see
     * the trust statement above. Twenty-five leaf rules across three levels of
     * OR nesting is past any tree a person builds by hand and far short of one
     * that costs anything to compile.
     */
    public const int DEFAULT_MAX_RULES = 25;

    public const int DEFAULT_MAX_NESTING_DEPTH = 3;

    /**
     * The keys a leaf rule may carry, and the keys an `or` node may carry.
     * Exhaustive on purpose: an unrecognized key is refused rather than
     * ignored, because an ignored key is a place for a future setting to be
     * silently accepted by an old server.
     */
    private const array LEAF_KEYS = ['type', 'operator', 'settings'];

    private const array OR_KEYS = ['type', 'groups'];

    /**
     * @param  list<Rule|OrGroup>  $nodes
     */
    public function __construct(public array $nodes) {}

    public static function empty(): self
    {
        return new self([]);
    }

    /**
     * Validates a raw tree against the authored constraint set and returns the
     * compiled-safe form. Throws InvalidRuleTree on anything it does not
     * recognize; never returns a partially accepted tree.
     *
     * @param  array<string, Constraint>  $constraints  keyed by constraint name
     *
     * @throws InvalidRuleTree
     */
    public static function fromState(
        mixed $raw,
        array $constraints,
        int $maxRules = self::DEFAULT_MAX_RULES,
        int $maxNestingDepth = self::DEFAULT_MAX_NESTING_DEPTH,
    ): self {
        $count = 0;

        return self::parseList($raw, $constraints, 1, $maxRules, $maxNestingDepth, $count);
    }

    /**
     * @param  array<string, Constraint>  $constraints
     *
     * @throws InvalidRuleTree
     */
    private static function parseList(
        mixed $raw,
        array $constraints,
        int $depth,
        int $maxRules,
        int $maxNestingDepth,
        int &$count,
    ): self {
        // Depth first, before a single child is touched: a hostile payload must
        // not be able to drive recursion past the bound just by being deep.
        if ($depth > $maxNestingDepth) {
            throw new InvalidRuleTree(sprintf('The rule tree nests deeper than the %d levels this query builder allows.', $maxNestingDepth));
        }

        if ($raw === null || $raw === '') {
            return self::empty();
        }

        if (! is_array($raw) || ! array_is_list($raw)) {
            throw new InvalidRuleTree('A rule tree is a list of rules.');
        }

        $nodes = [];

        foreach ($raw as $index => $entry) {
            if (! is_array($entry)) {
                throw new InvalidRuleTree(sprintf('Rule %d is not a rule object.', $index));
            }

            $type = $entry['type'] ?? null;

            if (! is_string($type) || $type === '') {
                throw new InvalidRuleTree(sprintf('Rule %d carries no constraint type.', $index));
            }

            $nodes[] = $type === self::OR_TYPE
                ? self::parseOrGroup($entry, $index, $constraints, $depth, $maxRules, $maxNestingDepth, $count)
                : self::parseLeaf($entry, $index, $type, $constraints, $maxRules, $count);
        }

        return new self($nodes);
    }

    /**
     * @param  array<array-key, mixed>  $entry
     * @param  array<string, Constraint>  $constraints
     *
     * @throws InvalidRuleTree
     */
    private static function parseOrGroup(
        array $entry,
        int $index,
        array $constraints,
        int $depth,
        int $maxRules,
        int $maxNestingDepth,
        int &$count,
    ): OrGroup {
        self::assertKeys($entry, self::OR_KEYS, sprintf('Rule %d', $index));

        $groups = $entry['groups'] ?? null;

        if (! is_array($groups) || ! array_is_list($groups)) {
            throw new InvalidRuleTree(sprintf('Rule %d is an "or" node, so its groups must be a list.', $index));
        }

        // A single group is not a disjunction, and the client never produces
        // one: it is the AND-list it wraps, with a level of nesting that
        // canonical minimisation would have removed. Refused rather than
        // flattened, so the wire has exactly one spelling per meaning.
        if (count($groups) < 2) {
            throw new InvalidRuleTree(sprintf('Rule %d is an "or" node with %d group(s); an "or" joins at least two.', $index, count($groups)));
        }

        $parsed = [];

        foreach ($groups as $groupIndex => $group) {
            if (! is_array($group) || array_keys($group) !== ['rules']) {
                throw new InvalidRuleTree(sprintf('Group %d of rule %d must carry exactly a "rules" list.', $groupIndex, $index));
            }

            $parsed[] = self::parseList($group['rules'], $constraints, $depth + 1, $maxRules, $maxNestingDepth, $count);
        }

        return new OrGroup($parsed);
    }

    /**
     * @param  array<array-key, mixed>  $entry
     * @param  array<string, Constraint>  $constraints
     *
     * @throws InvalidRuleTree
     */
    private static function parseLeaf(
        array $entry,
        int $index,
        string $type,
        array $constraints,
        int $maxRules,
        int &$count,
    ): Rule {
        $count++;

        if ($count > $maxRules) {
            throw new InvalidRuleTree(sprintf('The rule tree carries more than the %d rules this query builder allows.', $maxRules));
        }

        self::assertKeys($entry, self::LEAF_KEYS, sprintf('Rule %d', $index));

        $constraint = $constraints[$type] ?? null;

        if (! $constraint instanceof Constraint) {
            throw new InvalidRuleTree(sprintf('Rule %d names the constraint "%s", which this query builder does not offer.', $index, $type));
        }

        $rawOperator = $entry['operator'] ?? null;

        if (! is_string($rawOperator) || $rawOperator === '') {
            throw new InvalidRuleTree(sprintf('Rule %d carries no operator.', $index));
        }

        // v5's encoding: the inverse rides the operator string as a ".inverse"
        // suffix rather than a sibling flag, because the two directions are one
        // select in the UI (`Constraint::getOperatorSelectOptions()`, v5.7.6).
        $inverse = str_ends_with($rawOperator, '.inverse');
        $operatorName = $inverse ? substr($rawOperator, 0, -strlen('.inverse')) : $rawOperator;

        $operator = $constraint->operator($operatorName);

        if (! $operator instanceof Operator) {
            throw new InvalidRuleTree(sprintf('Rule %d names the operator "%s", which the constraint "%s" does not offer.', $index, $operatorName, $type));
        }

        return new Rule($constraint, $operator, self::parseSettings($entry['settings'] ?? [], $operator, $constraint, $index), $inverse);
    }

    /**
     * Exactly the operator's declared keys, no more and no fewer, each carrying
     * a value its kind accepts. "No fewer" is what makes the D4b policy hold:
     * an incomplete rule never reaches the wire, and one that does is refused
     * rather than dropped.
     *
     * @return array<string, mixed>
     *
     * @throws InvalidRuleTree
     */
    private static function parseSettings(mixed $raw, Operator $operator, Constraint $constraint, int $index): array
    {
        $declared = $operator->settingNames();

        if ($declared === []) {
            if ($raw !== [] && $raw !== null && $raw !== '') {
                throw new InvalidRuleTree(sprintf('Rule %d carries settings, but the operator "%s" takes none.', $index, $operator->name));
            }

            return [];
        }

        if (! is_array($raw)) {
            throw new InvalidRuleTree(sprintf('Rule %d carries no settings, but the operator "%s" requires %s.', $index, $operator->name, implode(', ', $declared)));
        }

        $supplied = array_keys($raw);
        sort($supplied);
        $expected = $declared;
        sort($expected);

        if ($supplied !== $expected) {
            throw new InvalidRuleTree(sprintf('Rule %d must carry exactly the settings %s for the operator "%s"; it carries %s.', $index, implode(', ', $expected), $operator->name, $supplied === [] ? 'none' : implode(', ', array_map(strval(...), $supplied))));
        }

        $settings = [];

        foreach ($operator->settings as $setting) {
            $settings[$setting->name] = self::coerce($raw[$setting->name], $setting, $constraint, $index);
        }

        return $settings;
    }

    /**
     * @throws InvalidRuleTree
     */
    private static function coerce(mixed $value, Setting $setting, Constraint $constraint, int $index): mixed
    {
        $refuse = static fn (string $wanted): never => throw new InvalidRuleTree(sprintf('Rule %d\'s "%s" setting must be %s.', $index, $setting->name, $wanted));

        return match ($setting->kind) {
            SettingKind::Text => is_string($value) && $value !== '' ? $value : $refuse('a non-empty string'),
            SettingKind::Number => self::numeric($value) ?? $refuse('a number'),
            SettingKind::Integer => self::integer($value) ?? $refuse('a whole number'),
            SettingKind::Date => self::date($value) ?? $refuse('a Y-m-d date'),
            SettingKind::Month => self::bounded($value, 1, 12) ?? $refuse('a month from 1 to 12'),
            SettingKind::Year => self::bounded($value, 1000, 9999) ?? $refuse('a four-digit year'),
            SettingKind::Option => self::option($value, $constraint) ?? $refuse('one of the constraint\'s declared options'),
            SettingKind::OptionList => self::optionList($value, $constraint) ?? $refuse('a non-empty list of the constraint\'s declared options'),
            SettingKind::Count => self::count($value) ?? $refuse('a whole number of at least 1'),
            SettingKind::Aggregate => self::aggregate($value) ?? $refuse('one of '.implode(', ', array_map(static fn (Aggregate $a): string => $a->value, Aggregate::vocabulary()))),
            SettingKind::RelatedKey => self::relatedKey($value, $constraint) ?? $refuse('the key of a record this constraint\'s relationship offers'),
            SettingKind::RelatedKeyList => self::relatedKeyList($value, $constraint) ?? $refuse('a non-empty list of keys this constraint\'s relationship offers'),
            SettingKind::DatePresetKind => self::datePreset($value, $constraint) ?? $refuse('one of the presets this constraint offers'),
            SettingKind::Tense => self::tense($value) ?? $refuse('"past" or "future"'),
            SettingKind::DateUnitKind => self::dateUnit($value, $constraint) ?? $refuse('one of the units this constraint offers'),
            SettingKind::DateTime => self::dateTime($value) ?? $refuse('a Y-m-d H:i:s date and time'),
        };
    }

    /**
     * A related-record count. At least one, which is the minimum v5's own
     * control declares (`minValue(1)`) and never enforces on the way in.
     */
    private static function count(mixed $value): ?int
    {
        $integer = self::integer($value);

        return ($integer === null || $integer < 1) ? null : $integer;
    }

    private static function aggregate(mixed $value): ?Aggregate
    {
        return is_string($value) ? Aggregate::tryFrom($value) : null;
    }

    /**
     * THE ONE CHECK THAT ASKS THE DATABASE (ADR-0054 D2, slice 2). Every other
     * kind answers from the request and the authored declaration alone; a
     * related key can only be answered by the constraint's own scoped query, so
     * refusal here depends on data as well as on the payload. That is the
     * extension the slice makes to the boundary, and it is bounded by the same
     * maxRules the tree already carries: one round trip per relationship rule,
     * however many keys that rule names.
     */
    private static function relatedKey(mixed $value, Constraint $constraint): mixed
    {
        if (! is_string($value) && ! is_int($value) && ! is_float($value)) {
            return null;
        }

        $resolved = $constraint->resolveRelatedKeys([$value]);

        return $resolved === null ? null : $resolved[0];
    }

    /**
     * @return list<mixed>|null
     */
    private static function relatedKeyList(mixed $value, Constraint $constraint): ?array
    {
        if (! is_array($value) || ! array_is_list($value) || $value === []) {
            return null;
        }

        return $constraint->resolveRelatedKeys($value);
    }

    private static function numeric(mixed $value): int|float|null
    {
        if (is_int($value) || is_float($value)) {
            return $value;
        }

        if (! is_string($value) || ! is_numeric($value)) {
            return null;
        }

        return $value + 0;
    }

    private static function integer(mixed $value): ?int
    {
        $numeric = self::numeric($value);

        if ($numeric === null || (float) $numeric !== floor((float) $numeric)) {
            return null;
        }

        return (int) $numeric;
    }

    private static function date(mixed $value): ?string
    {
        if (! is_string($value) || ! Carbon::canBeCreatedFromFormat($value, 'Y-m-d')) {
            return null;
        }

        return $value;
    }

    /**
     * The widened shape DateConstraint::time() accepts (SettingKind::DateTime):
     * the same check as date(), against `Y-m-d H:i:s` instead of `Y-m-d`.
     */
    private static function dateTime(mixed $value): ?string
    {
        if (! is_string($value) || ! Carbon::canBeCreatedFromFormat($value, 'Y-m-d H:i:s')) {
            return null;
        }

        return $value;
    }

    /**
     * Membership against the OWNING constraint's own preset vocabulary, not
     * DatePreset's whole case list: a time-only preset is a real enum member
     * but not one a constraint without time() offers (SettingKind::DatePresetKind).
     */
    private static function datePreset(mixed $value, Constraint $constraint): ?DatePreset
    {
        if (! is_string($value)) {
            return null;
        }

        $preset = DatePreset::tryFrom($value);

        if ($preset === null) {
            return null;
        }

        $hasTime = $constraint instanceof DateConstraint && $constraint->hasTime();

        return in_array($preset, DatePreset::vocabulary($hasTime), true) ? $preset : null;
    }

    /**
     * The DateUnit twin of datePreset(): a time unit (second/minute/hour) is
     * refused on a constraint without time() (SettingKind::DateUnitKind).
     */
    private static function dateUnit(mixed $value, Constraint $constraint): ?DateUnit
    {
        if (! is_string($value)) {
            return null;
        }

        $unit = DateUnit::tryFrom($value);

        if ($unit === null) {
            return null;
        }

        $hasTime = $constraint instanceof DateConstraint && $constraint->hasTime();

        return ($hasTime || ! $unit->isTimeUnit()) ? $unit : null;
    }

    /**
     * v5's two tenses (SettingKind::Tense), plain strings rather than an enum;
     * see the kind's own docblock for why.
     */
    private static function tense(mixed $value): ?string
    {
        return (is_string($value) && in_array($value, ['past', 'future'], true)) ? $value : null;
    }

    private static function bounded(mixed $value, int $min, int $max): ?int
    {
        $integer = self::integer($value);

        return ($integer === null || $integer < $min || $integer > $max) ? null : $integer;
    }

    /**
     * Membership against the constraint's declared options, comparing as
     * strings because a query string carries every value as one, then returning
     * the DECLARED value so the query binds the author's own type rather than
     * the client's stringification.
     */
    private static function option(mixed $value, Constraint $constraint): mixed
    {
        if (! is_string($value) && ! is_int($value) && ! is_float($value)) {
            return null;
        }

        foreach ($constraint->optionWhitelist() as $declared) {
            if (! is_string($declared) && ! is_int($declared) && ! is_float($declared)) {
                continue;
            }

            if ((string) $declared === (string) $value) {
                return $declared;
            }
        }

        return null;
    }

    /**
     * @return list<mixed>|null
     */
    private static function optionList(mixed $value, Constraint $constraint): ?array
    {
        if (! is_array($value) || ! array_is_list($value) || $value === []) {
            return null;
        }

        $members = [];

        foreach ($value as $member) {
            $resolved = self::option($member, $constraint);

            if ($resolved === null) {
                return null;
            }

            $members[] = $resolved;
        }

        return $members;
    }

    /**
     * @param  array<array-key, mixed>  $entry
     * @param  list<string>  $allowed
     *
     * @throws InvalidRuleTree
     */
    private static function assertKeys(array $entry, array $allowed, string $subject): void
    {
        foreach (array_keys($entry) as $key) {
            if (! in_array($key, $allowed, true)) {
                throw new InvalidRuleTree(sprintf('%s carries the unknown key "%s". A rule carries %s.', $subject, (string) $key, implode(', ', $allowed)));
            }
        }
    }

    public function isEmpty(): bool
    {
        return $this->nodes === [];
    }

    public function ruleCount(): int
    {
        $count = 0;

        foreach ($this->nodes as $node) {
            $count += $node instanceof OrGroup ? $node->ruleCount() : 1;
        }

        return $count;
    }

    /**
     * Applies the whole tree as ONE grouped condition, so a query builder
     * filter composes with the table's other filters, its search and its base
     * query without its own OR nodes escaping into theirs.
     *
     * @param  Builder<covariant Model>  $query
     * @return Builder<covariant Model>
     */
    public function apply(Builder $query): Builder
    {
        if ($this->isEmpty()) {
            return $query;
        }

        return $query->where(function (Builder $nested): void {
            $this->applyTo($nested);
        });
    }

    /**
     * The AND-list itself, ungrouped. Internal to the recursion: OrGroup calls
     * it inside a group it has already opened, and apply() calls it inside the
     * one it opens.
     *
     * @param  Builder<covariant Model>  $query
     * @return Builder<covariant Model>
     */
    public function applyTo(Builder $query): Builder
    {
        foreach ($this->nodes as $node) {
            $query = $node->apply($query);
        }

        return $query;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function toWire(): array
    {
        return array_map(
            static fn (Rule|OrGroup $node): array => $node->toWire(),
            $this->nodes,
        );
    }
}
