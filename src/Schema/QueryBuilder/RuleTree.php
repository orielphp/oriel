<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\QueryBuilder;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The boundary: a client's rule tree becomes a query here and nowhere else.
 *
 * The tree on the wire is a claim, not an instruction. Before any of it reaches a query, the whole
 * tree is validated against the authored constraint set: every rule's `type` must name a declared
 * constraint, its `operator` one that constraint offers, its `settings` keys exactly those the
 * operator declares, and every value must satisfy its setting's kind. Shape is checked at every
 * level before it is walked, and depth and leaf count are bounded before recursion.
 *
 * A tree failing any check is refused whole, never trimmed or partly applied: `InvalidRuleTree` is
 * thrown and no rule touches the query. A dropped rule makes the result set larger, returning rows
 * the request asked to exclude, invisibly to the caller.
 *
 * What v5 trusts that Oriel does not. An unrecognised constraint or operator is silently skipped
 * in both v5 compilers, the widening above. The tree's shape is read unguarded (`$rule['type']`,
 * `$rule['data']['groups']` and so on). Depth and count are unbounded by default:
 * `exceedsRuleLimits()` returns false while both limits are null, which they default to. A select
 * value's membership is unchecked. That is defensible for v5, whose tree is Livewire state behind
 * an authenticated session; Oriel's arrives in a query string.
 *
 * The column is the one thing the tree never supplies: a rule names a constraint and the
 * constraint names the column, the discipline sort and search follow too.
 */
final readonly class RuleTree
{
    public const string OR_TYPE = 'or';

    /**
     * Bounds a tree carries when its author names none; v5 leaves both off. Twenty-five leaf rules
     * across three levels of OR nesting is past any hand-built tree and far short of one that
     * costs anything to compile.
     */
    public const int DEFAULT_MAX_RULES = 25;

    public const int DEFAULT_MAX_NESTING_DEPTH = 3;

    /**
     * The keys a leaf rule and an `or` node may carry. Exhaustive: an unrecognised key is refused,
     * because an ignored key is where a future setting would be silently accepted by an old
     * server.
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
        // Depth first, before any child is touched, so a hostile payload cannot drive recursion
        // past the bound by being deep.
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

        // A single group is not a disjunction and the client never produces one: it is the
        // AND-list it wraps with a redundant level. Refused rather than flattened, so the wire has
        // one spelling per meaning.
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

        // v5's encoding: the inverse rides the operator string as a ".inverse" suffix rather than
        // a sibling flag, since the two directions are one select in the UI.
        $inverse = str_ends_with($rawOperator, '.inverse');
        $operatorName = $inverse ? substr($rawOperator, 0, -strlen('.inverse')) : $rawOperator;

        $operator = $constraint->operator($operatorName);

        if (! $operator instanceof Operator) {
            throw new InvalidRuleTree(sprintf('Rule %d names the operator "%s", which the constraint "%s" does not offer.', $index, $operatorName, $type));
        }

        return new Rule($constraint, $operator, self::parseSettings($entry['settings'] ?? [], $operator, $constraint, $index), $inverse);
    }

    /**
     * Exactly the operator's declared keys, no more and no fewer, each carrying a value its kind
     * accepts. "No fewer" means an incomplete rule is refused rather than dropped.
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
     * A related-record count, at least one: the minimum v5's control declares (`minValue(1)`) and
     * never enforces on the way in.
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
     * The one check that asks the database: a related key can only be answered by the constraint's
     * own scoped query, so refusal here depends on data as well as the payload. Bounded by the
     * tree's maxRules: one round trip per relationship rule, however many keys it names.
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
     * The widened shape DateConstraint::time() accepts (SettingKind::DateTime): date()'s check
     * against `Y-m-d H:i:s` instead of `Y-m-d`.
     */
    private static function dateTime(mixed $value): ?string
    {
        if (! is_string($value) || ! Carbon::canBeCreatedFromFormat($value, 'Y-m-d H:i:s')) {
            return null;
        }

        return $value;
    }

    /**
     * Membership against the owning constraint's preset vocabulary, not DatePreset's whole case
     * list: a time-only preset is a real member but not one a constraint without time() offers.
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

        return in_array($preset, DatePreset::vocabulary($constraint->hasTime()), true) ? $preset : null;
    }

    /**
     * The DateUnit twin of datePreset(): a time unit (second, minute, hour) is refused on a
     * constraint without time().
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

        return ($constraint->hasTime() || ! $unit->isTimeUnit()) ? $unit : null;
    }

    /** v5's two tenses, plain strings rather than an enum; see SettingKind::Tense. */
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
     * Membership against the constraint's declared options, compared as strings because a query
     * string carries every value as one, then answered with the declared value so the query binds
     * the author's type rather than the client's stringification.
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
     * Applies the whole tree as one grouped condition, so a query builder filter composes with the
     * table's other filters, search and base query without its OR nodes escaping into theirs.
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
     * The AND-list itself, ungrouped, for the recursion: OrGroup calls it inside the group it
     * opened, and apply() inside the one it opens.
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
