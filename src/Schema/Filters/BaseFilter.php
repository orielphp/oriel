<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Filters;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Fields\RuleBuilder;
use Oriel\Oriel\Schema\Concerns\EvaluatesClosures;
use Oriel\Oriel\Schema\Concerns\ResolvesChrome;
use Oriel\Oriel\Schema\Contracts\ParsesFilterState;
use Oriel\Oriel\Schema\Filters\Concerns\HasIndicators;

/**
 * The shared filter base (ADR-0030). Like a column, a filter is not a node: it
 * serializes into the table node's `filters` array through toArray(), and the
 * table's HasFilters concern drives its request resolution (parseValue and
 * defaultValue feed the whitelisted applied set) and its query application
 * (apply). The name mirrors Filament's own BaseFilter.
 */
abstract class BaseFilter
{
    use EvaluatesClosures;
    use HasIndicators;
    use ResolvesChrome;

    protected ?string $label = null;

    protected mixed $default = null;

    /**
     * The filter's own schema (ADR-0051 D1), when it carries one instead of its
     * built-in control. Only a query-closure Filter supports this; see schema().
     *
     * @var list<Component>
     */
    protected array $schema = [];

    final protected function __construct(protected readonly string $name) {}

    public static function make(string $name): static
    {
        return new static($name);
    }

    public function label(?string $label): static
    {
        $this->label = $label;

        return $this;
    }

    /**
     * The filter's default state (Filament's HasDefaultState), applied whenever
     * the URL carries no verdict for the filter. A present-but-empty parameter
     * (`filter[name]=`) reads as explicitly cleared and overrides the default
     * (ADR-0030 D2, the explicit-clear dialect).
     */
    public function default(mixed $default = true): static
    {
        if ($this->schema !== []) {
            throw new InvalidArgumentException(sprintf('The filter "%s" carries a schema, so a filter-level default() has nothing to apply to: each field in the schema declares its own default(). Move the value onto the field.', $this->name));
        }

        $this->default = $default;

        return $this;
    }

    /**
     * The filter's own schema, replacing its built-in control (ADR-0051 D1).
     * Any schema component may appear, layout components included, so the
     * ADR-0028/0032 vocabulary composes here rather than a parallel mini one.
     *
     * Refused on a filter whose application reads its own state keys, which is
     * every type but the query-closure Filter: v5 accepts the combination and
     * then silently breaks, because `SelectFilter::apply()` reads `$data['value']`
     * / `$data['values']` (`packages/tables/src/Filters/SelectFilter.php:165`,
     * v5.7.5) and a custom schema need not supply either. Oriel refuses at
     * construction instead.
     *
     * Typed as an open array rather than `list<Component>` deliberately: the
     * runtime guard below is what an author actually meets, and a narrowed
     * docblock would make the analyser call that guard dead while an app passing
     * junk still reached it.
     *
     * @param  array<array-key, mixed>  $components
     */
    public function schema(array $components): static
    {
        if (! $this->supportsSchema()) {
            throw new InvalidArgumentException(sprintf('The filter "%s" cannot carry a schema: its application reads its own state, so a schema would replace the control while leaving the query looking for keys the schema does not supply. Use Filter::make("%s")->schema([...])->query(...), whose application is your own closure.', $this->name, $this->name));
        }

        if ($this->default !== null) {
            throw new InvalidArgumentException(sprintf('The filter "%s" declares default(), which a schema has nothing to apply to: each field in the schema declares its own default(). Drop the filter-level default.', $this->name));
        }

        $schema = [];

        foreach ($components as $component) {
            if (! $component instanceof Component) {
                throw new InvalidArgumentException(sprintf('The filter "%s" schema takes schema components; %s is not one.', $this->name, get_debug_type($component)));
            }

            $schema[] = $component;
        }

        $this->schema = $schema;

        return $this;
    }

    public function hasSchema(): bool
    {
        return $this->schema !== [];
    }

    /**
     * Whether this type's application can survive its control being replaced.
     * Only the query-closure Filter can, because only its application is the
     * author's own closure.
     */
    protected function supportsSchema(): bool
    {
        return false;
    }

    public function name(): string
    {
        return $this->name;
    }

    /**
     * The normalized applied value for this filter's slice of the query string,
     * or null when nothing in it survives the whitelist (ADR-0030 D2, reshaped
     * by ADR-0051 D1). The slice is the array under `filter[name]`, so every
     * filter's state is field-keyed on the wire: `filter[verified][value]=1`.
     *
     * A schema filter's fields are whitelisted by NAME here and their values
     * ride as bound query parameters, exactly as an async select filter's do
     * (ADR-0031 D7): a date or text field has no option vocabulary to check a
     * value against, and the value reaches the database only through the
     * author's own closure, never as a column name.
     *
     * @param  array<array-key, mixed>  $raw
     */
    final public function parseState(array $raw): mixed
    {
        return $this->schema === []
            ? $this->parseTypedState($raw)
            : $this->parseSchemaState($raw);
    }

    /**
     * The per-type whitelist over the field-keyed slice. Each type owns the
     * field NAMES it reads, which are Filament v5's own: `isActive` for the base
     * filter, `value` for a ternary or single select, `values` for a multiple
     * one (`Filters/Filter.php`, `SelectFilter.php:165`, v5.7.5).
     *
     * @param  array<array-key, mixed>  $raw
     */
    abstract protected function parseTypedState(array $raw): mixed;

    /**
     * The schema whitelist: declared field names only, scalars and lists of
     * scalars only, blanks dropped. Returns null when nothing survives, and a
     * schema filter still applies then (see appliesWhenAbsent), which is v5's
     * reading too.
     *
     * @param  array<array-key, mixed>  $raw
     * @return array<string, mixed>|null
     */
    private function parseSchemaState(array $raw): ?array
    {
        $state = [];
        $structured = $this->structuredSchemaFields();

        foreach ($this->schemaFieldNames() as $field) {
            $value = $raw[$field] ?? null;

            // A STRUCTURED OWNER CLAIMS ITS CHILDREN'S NAMES TOO (ADR-0094). A
            // compound field serializes its children under dotted names
            // (`terms.0.word`), and those names are in this list beside the
            // owner's own. Left alone they would take a second copy of the same
            // reader input through the scalar branch, under a spelling that is
            // not the field's wire contract — which is how the dotted form came
            // to be the only half that survived before the owners parsed at all.
            if (self::isClaimedByOwner($field, $structured)) {
                continue;
            }

            // A component owning a shape the scalar whitelist cannot describe
            // parses its own slice and refuses what it does not accept
            // (ADR-0054 D3). The whitelist below is not widened to reach it:
            // widening it to "any nested array" would remove the check rather
            // than extend it.
            if (array_key_exists($field, $structured)) {
                $parsed = $structured[$field]->parseFilterState($value);

                if ($parsed !== null) {
                    $state[$field] = $parsed;
                }

                continue;
            }

            if (is_scalar($value) && (string) $value !== '') {
                $state[$field] = (string) $value;

                continue;
            }

            if (! is_array($value)) {
                continue;
            }

            $members = [];

            foreach ($value as $member) {
                if (is_scalar($member) && (string) $member !== '') {
                    $members[] = (string) $member;
                }
            }

            if ($members !== []) {
                $state[$field] = $members;
            }
        }

        return $state === [] ? null : $state;
    }

    /**
     * The names a schema filter's STATE is keyed by: every declared field that
     * a compound owner does not claim, so `terms` and never `terms.0.word`.
     * What an indicator's removeField() may name (ADR-0097 D2).
     *
     * @return list<string>
     */
    protected function stateFieldNames(): array
    {
        $structured = $this->structuredSchemaFields();

        return array_values(array_filter(
            $this->schemaFieldNames(),
            static fn (string $field): bool => ! self::isClaimedByOwner($field, $structured),
        ));
    }

    /**
     * Every field name the schema declares, gathered from the serialized nodes
     * so a field nested inside a Grid or Section is found exactly as a top-level
     * one is.
     *
     * @return list<string>
     */
    public function schemaFieldNames(): array
    {
        return self::gatherFieldNames($this->schemaNodes());
    }

    /**
     * Every rule builder this filter owns (ADR-0054 slice 2), so the table can
     * bind its model to the constraints that reach a relation before anything
     * serializes. Found by walking the schema, which covers the hand-composed
     * door; the QueryBuilder filter composes its rule builder privately and
     * overrides this to name it, so BOTH authoring surfaces are bound by one
     * caller rather than by two that could drift.
     *
     * @return list<RuleBuilder>
     */
    public function ruleBuilders(): array
    {
        return array_values(array_filter(
            $this->structuredSchemaFields(),
            static fn (ParsesFilterState $field): bool => $field instanceof RuleBuilder,
        ));
    }

    /**
     * Whether a field name is a DESCENDANT of a structured owner, and so
     * already covered by that owner's own parse.
     *
     * @param  array<string, ParsesFilterState>  $structured
     */
    private static function isClaimedByOwner(string $field, array $structured): bool
    {
        foreach (array_keys($structured) as $owner) {
            if ($owner !== $field && str_starts_with($field, $owner.'.')) {
                return true;
            }
        }

        return false;
    }

    /**
     * The schema components that own a structured state slice (ADR-0054 D3),
     * keyed by the state name each claims. Walked over the COMPONENTS rather
     * than the serialized nodes, because the parser is a PHP capability and a
     * node is only its wire shadow.
     *
     * @return array<string, ParsesFilterState>
     */
    private function structuredSchemaFields(): array
    {
        $owners = [];

        foreach ($this->schema as $component) {
            foreach ($component->subtreeComponents() as $descendant) {
                if ($descendant instanceof ParsesFilterState) {
                    $owners[$descendant->filterStateName()] = $descendant;
                }
            }
        }

        return $owners;
    }

    /**
     * @param  list<array<string, mixed>>  $nodes
     * @return list<string>
     */
    private static function gatherFieldNames(array $nodes): array
    {
        $names = [];

        foreach ($nodes as $node) {
            $props = $node['props'] ?? [];
            $name = is_array($props) ? ($props['name'] ?? null) : null;

            if (is_string($name) && $name !== '' && ! in_array($name, $names, true)) {
                $names[] = $name;
            }

            $children = $node['children'] ?? null;

            if (! is_array($children)) {
                continue;
            }

            $nested = [];

            foreach ($children as $child) {
                if (is_array($child)) {
                    /** @var array<string, mixed> $child */
                    $nested[] = $child;
                }
            }

            foreach (self::gatherFieldNames($nested) as $nestedName) {
                if (! in_array($nestedName, $names, true)) {
                    $names[] = $nestedName;
                }
            }
        }

        return $names;
    }

    /**
     * The schema's serialized nodes.
     *
     * @return list<array<string, mixed>>
     */
    protected function schemaNodes(): array
    {
        return array_map(static function (Component $component): array {
            // A filter's schema travels field-keyed through the query string and
            // is re-read per request; there is no re-evaluation endpoint behind
            // it, so a live() field here is inert (the fifth election, 0c C2).
            $component->markReactivityUnavailable('a filter schema');

            // Nor is a deferred container: the page pass never sees a filter's
            // schema, so deferLoading() here would do nothing (ADR-0099).
            $component->refuseDeferredContainers('a filter schema', includeSelf: true);

            return $component->toNode();
        }, $this->schema);
    }

    /**
     * The normalized default applied value, or null when the filter carries no
     * usable default. The default passes the same per-type whitelist a request
     * value does, so a misdeclared default is dropped, never applied.
     */
    abstract public function defaultValue(): mixed;

    /**
     * Applies the filter's resolved value to the query. The (mutated) builder is
     * returned so rendering and the ADR-0022 resolution API share one applier.
     *
     * @param  Builder<covariant Model>  $query
     * @return Builder<covariant Model>
     */
    abstract public function apply(Builder $query, mixed $value): Builder;

    /**
     * Whether the in-memory record matcher (ADR-0022 D2) can express this
     * filter. A closure-backed or relationship-backed filter is Builder-bound,
     * so matchingKeys() on a records() table that declares one throws loudly
     * rather than silently over-matching (ADR-0030 D7).
     */
    abstract public function supportsInMemory(): bool;

    /**
     * The in-memory twin of apply() for a records() array source. Only called
     * when supportsInMemory() is true.
     *
     * @param  array<string, mixed>  $record
     */
    abstract public function matchesRecord(array $record, mixed $value): bool;

    /**
     * Whether apply() participates even when the filter is unset, receiving a
     * null value. Only a ternary with a custom blank branch opts in (ADR-0030
     * D3, matching Filament's composed closure).
     */
    public function appliesWhenAbsent(): bool
    {
        return false;
    }

    /**
     * The filter's wire object (ADR-0030 D7): presentation only, never a
     * closure. The applied value is added by the table.
     *
     * @return array<string, mixed>
     */
    abstract public function toArray(): array;

    /**
     * The applied value as the FIELD-KEYED form the client writes back to the
     * URL (ADR-0051 D1). Every filter answers in one shape, so the client's URL
     * writer needs no per-type knowledge: it writes `filter[name][field]=value`
     * for each pair it is given, and a list value writes one bracketed member
     * per entry.
     *
     * A value that is neither a scalar nor a list of them (the ADR-0054 rule
     * tree is the first) rides nested, and the client's URL writer recurses
     * through it. Widening this contract from `string|list<string>` was
     * additive: no existing filter produces anything else.
     *
     * @return array<string, mixed>
     */
    final public function wireValue(mixed $applied): array
    {
        if ($this->schema !== []) {
            if (! is_array($applied)) {
                return [];
            }

            $structured = $this->structuredSchemaFields();
            $wire = [];

            foreach ($applied as $field => $value) {
                $wire[$field] = array_key_exists($field, $structured)
                    ? $structured[$field]->filterStateWire($value)
                    : $value;
            }

            return $wire;
        }

        return $this->typedWireValue($applied);
    }

    /**
     * @return array<string, mixed>
     */
    abstract protected function typedWireValue(mixed $applied): array;

    protected function resolvedLabel(): string
    {
        return $this->label ?? Str::headline($this->name);
    }

    /**
     * The shared wire tail: the hasDefault marker rides any defaulted filter so
     * the client writes the explicit-clear form instead of deleting the
     * parameter (ADR-0030 D4).
     *
     * @param  array<string, mixed>  $wire
     * @return array<string, mixed>
     */
    protected function withDefaultMarker(array $wire): array
    {
        if ($this->defaultValue() !== null) {
            $wire['hasDefault'] = true;
        }

        return $wire;
    }
}
