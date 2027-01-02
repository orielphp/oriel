<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Filters;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Fields\RuleBuilder;
use Oriel\Oriel\Schema\Concerns\Configurable;
use Oriel\Oriel\Schema\Concerns\EvaluatesClosures;
use Oriel\Oriel\Schema\Concerns\ResolvesChrome;
use Oriel\Oriel\Schema\Contracts\ParsesFilterState;
use Oriel\Oriel\Schema\Enums\TableRegion;
use Oriel\Oriel\Schema\Filters\Concerns\HasIndicators;
use Oriel\Oriel\Schema\Support\DerivedLabel;
use Oriel\Oriel\Schema\Support\GridVocabulary;
use Oriel\Oriel\Support\RequestMemo;

/**
 * The shared filter base, under v5's BaseFilter name. Like a column, a filter is not a node: it
 * serializes into the table node's `filters` array through toArray(), and the table's
 * HasFilters concern drives its request resolution (parseValue and defaultValue feed the
 * whitelisted applied set) and its query application (apply).
 */
abstract class BaseFilter
{
    use Configurable;
    use EvaluatesClosures;
    use HasIndicators;
    use ResolvesChrome;

    protected string|Closure|null $label = null;

    protected mixed $default = null;

    private bool|Closure $hidden = false;

    private bool|Closure $visible = true;

    private ?RequestMemo $hiddenMemo = null;

    /** @var int|string|array<string, int|string|null>|Closure|null */
    private int|string|array|Closure|null $columnSpan = null;

    /** @var int|string|array<string, int|string|null>|Closure|null */
    private int|string|array|Closure|null $columnStart = null;

    private TableRegion|string|Closure|null $placement = null;

    /**
     * The filter's own schema, when it carries one instead of its built-in control. Only a
     * query-closure Filter supports this; see schema().
     *
     * @var list<Component>
     */
    protected array $schema = [];

    final protected function __construct(protected readonly string $name) {}

    public static function make(string $name): static
    {
        return static::makeWith($name, static fn (): null => null);
    }

    /**
     * make() with a factory's own defaults applied before configureUsing() runs, as v5 does, so an
     * application default wins over a factory's (TrashedFilter).
     *
     * @internal
     *
     * @param  Closure(static): mixed  $setUp
     */
    public static function makeWith(string $name, Closure $setUp): static
    {
        $filter = new static($name);
        $setUp($filter);
        $filter->configure();

        return $filter;
    }

    /**
     * A hidden filter leaves the table's declared set for this request, so it draws no control,
     * applies nothing and its `filter[name]` parameter is dropped like an undeclared one. hidden()
     * wins outright; visible() is consulted only when it did not.
     */
    public function hidden(bool|Closure $condition = true): static
    {
        $this->hidden = $condition;
        $this->hiddenMemo = null;

        return $this;
    }

    public function visible(bool|Closure $condition = true): static
    {
        $this->visible = $condition;
        $this->hiddenMemo = null;

        return $this;
    }

    public function isHidden(): bool
    {
        // A condition is asked once per request and reader, not once per row and read.
        if ($this->hidden instanceof Closure || $this->visible instanceof Closure) {
            return ($this->hiddenMemo ??= new RequestMemo)->remember($this->resolveHidden(...));
        }

        return $this->resolveHidden();
    }

    private function resolveHidden(): bool
    {
        if ((bool) $this->evaluate($this->hidden)) {
            return true;
        }

        return ! (bool) $this->evaluate($this->visible);
    }

    public function isVisible(): bool
    {
        return ! $this->isHidden();
    }

    /**
     * The filter's span in the filters form grid, the shared grid vocabulary.
     *
     * @param  int|string|array<string, int|string|null>|Closure|null  $span
     */
    public function columnSpan(int|string|array|Closure|null $span): static
    {
        if ($span !== null && ! $span instanceof Closure) {
            GridVocabulary::normalizeSpan($span);
        }

        $this->columnSpan = $span;

        return $this;
    }

    /**
     * The grid line the filter starts on in the filters form, the shared grid vocabulary.
     *
     * @param  int|string|array<string, int|string|null>|Closure|null  $start
     */
    public function columnStart(int|string|array|Closure|null $start): static
    {
        if ($start !== null && ! $start instanceof Closure) {
            GridVocabulary::normalizeStart($start);
        }

        $this->columnStart = $start;

        return $this;
    }

    /** Whether the filter is drawn in a table region instead of the filters form. */
    public function isPlacedInRegion(): bool
    {
        return $this->evaluate($this->placement) !== null;
    }

    public function columnSpanFull(): static
    {
        return $this->columnSpan(['default' => 'full']);
    }

    /**
     * The span a filter takes when the author sets none; the wire is minimised against it.
     *
     * @return int|string|array<string, int|string>
     */
    protected function defaultColumnSpan(): int|string|array
    {
        return 1;
    }

    /**
     * Draws the filter in one of its table's regions instead of the filters layout. It still writes
     * the table's filter state and, unless the table applies filters live, waits for Apply.
     */
    public function placement(TableRegion|string|Closure|null $region): static
    {
        if (is_string($region)) {
            self::regionFrom($region);
        }

        $this->placement = $region;

        return $this;
    }

    private static function regionFrom(string $region): TableRegion
    {
        return TableRegion::tryFrom($region) ?? throw new InvalidArgumentException(sprintf(
            'The filter placement "%s" is not one of the table\'s regions: %s.',
            $region,
            implode(', ', array_map(static fn (TableRegion $case): string => $case->value, TableRegion::cases())),
        ));
    }

    public function label(string|Closure|null $label): static
    {
        $this->label = $label;

        return $this;
    }

    /**
     * The filter's default state, applied whenever the URL carries no verdict for the filter. A
     * present but empty parameter (`filter[name]=`) reads as explicitly cleared and overrides the
     * default.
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
     * The filter's own schema, replacing its built-in control. Any schema component may appear,
     * layout components included.
     *
     * Refused on a filter whose application reads its own state keys, which is every type but the
     * query-closure Filter: `SelectFilter::apply()` reads `$data['value']` or `$data['values']`,
     * which a custom schema need not supply.
     *
     * Typed as an open array rather than `list<Component>`: the runtime guard below is what an
     * author meets, and a narrow docblock would make the analyser call that guard dead while junk
     * still reached it.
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
     * Whether this type's application survives its control being replaced. Only the query-closure
     * Filter's does, since its application is the author's own closure.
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
     * The normalized applied value for this filter's slice of the query string, or null when
     * nothing survives the whitelist. The slice is the array under `filter[name]`, so every
     * filter's state is field-keyed: `filter[verified][value]=1`.
     *
     * A schema filter's fields are whitelisted by name and their values ride as bound query
     * parameters, as an async select filter's do: a date or text field has no option vocabulary to
     * check against, and the value reaches the database only through the author's closure, never
     * as a column name.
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
     * The per-type whitelist over the field-keyed slice. Each type owns the field names it reads,
     * v5's own: `isActive` for the base filter, `value` for a ternary or single select, `values`
     * for a multiple one.
     *
     * @param  array<array-key, mixed>  $raw
     */
    abstract protected function parseTypedState(array $raw): mixed;

    /**
     * The schema whitelist: declared field names only, scalars and lists of scalars only, blanks
     * dropped. Null when nothing survives, and a schema filter still applies then (see
     * appliesWhenAbsent), as in v5.
     *
     * @param  array<array-key, mixed>  $raw
     * @param  list<string>|null  $fields  The declared names, when a caller already holds the nodes.
     * @return array<string, mixed>|null
     */
    private function parseSchemaState(array $raw, ?array $fields = null): ?array
    {
        $state = [];
        $structured = $this->structuredSchemaFields();

        foreach ($fields ?? $this->schemaFieldNames() as $field) {
            $value = $raw[$field] ?? null;

            // A structured owner claims its children's names too. A compound field serializes its
            // children under dotted names (`terms.0.word`), which sit in this list beside the
            // owner's own; left alone they would take a second copy of the reader's input through
            // the scalar branch, under a spelling that is not the field's wire contract.
            if (self::isClaimedByOwner($field, $structured)) {
                continue;
            }

            // A component owning a shape the scalar whitelist cannot describe parses its own slice
            // and refuses what it does not accept. The whitelist is not widened to reach it:
            // widening it to any nested array would remove the check.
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
     * The names a schema filter's state is keyed by: every declared field a compound owner does
     * not claim, so `terms` and never `terms.0.word`. What an indicator's removeField() may name.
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
     * Every field name the schema declares, gathered from the serialized nodes so a field nested
     * in a Grid or Section is found as a top-level one is.
     *
     * @return list<string>
     */
    public function schemaFieldNames(): array
    {
        return array_map(strval(...), array_keys(self::gatherFieldDefaults($this->schemaNodes())));
    }

    /**
     * Every rule builder this filter owns, so the table can bind its model to the constraints that
     * reach a relation before anything serializes. Found by walking the schema for the
     * hand-composed filter; the QueryBuilder filter composes its rule builder privately and
     * overrides this to name it, so both surfaces are bound by one caller.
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
     * Whether a field name is a descendant of a structured owner, and so covered by that owner's
     * own parse.
     *
     * @param  array<string, ParsesFilterState>  $structured
     */
    private static function isClaimedByOwner(string $field, array $structured): bool
    {
        return array_any(array_keys($structured), static fn (int|string $owner): bool => $owner !== $field && str_starts_with($field, $owner.'.'));
    }

    /**
     * The schema components that own a structured state slice, keyed by the state name each
     * claims. Walked over the components rather than the serialized nodes, because the parser is a
     * PHP capability and a node is only its wire shadow.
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
     * What the schema's fields declare with default(), through the whitelist a request value
     * passes, or null when none does.
     *
     * @param  list<array<string, mixed>>  $nodes  The schema's serialized nodes.
     * @return array<string, mixed>|null
     */
    protected function schemaDefaultState(array $nodes): ?array
    {
        $defaults = self::gatherFieldDefaults($nodes);

        return $this->parseSchemaState($defaults, array_map(strval(...), array_keys($defaults)));
    }

    /**
     * Every field under its name, null where it declares no default.
     *
     * @param  list<array<string, mixed>>  $nodes
     * @return array<array-key, mixed>
     */
    private static function gatherFieldDefaults(array $nodes): array
    {
        $defaults = [];

        foreach ($nodes as $node) {
            $props = $node['props'] ?? [];
            $name = is_array($props) ? ($props['name'] ?? null) : null;

            if (is_string($name) && $name !== '') {
                $defaults += [$name => $props['default'] ?? null];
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

            $defaults += self::gatherFieldDefaults($nested);
        }

        return $defaults;
    }

    /**
     * The schema's serialized nodes.
     *
     * @return list<array<string, mixed>>
     */
    protected function schemaNodes(): array
    {
        return array_map(static function (Component $component): array {
            // A filter's schema travels field-keyed through the query string and is re-read per
            // request, with no re-evaluation endpoint behind it, so a live() field here is inert.
            $component->markReactivityUnavailable('a filter schema');

            // Nor a deferred container: the page pass never sees a filter's schema, so
            // deferLoading() here would do nothing.
            $component->refuseDeferredContainers('a filter schema', includeSelf: true);

            return $component->toNode();
        }, $this->schema);
    }

    /**
     * The normalized default applied value, or null when the filter has no usable default. The
     * default passes the same per-type whitelist a request value does, so a misdeclared default is
     * dropped, never applied.
     */
    abstract public function defaultValue(): mixed;

    /**
     * Applies the filter's resolved value to the query, returning the builder so rendering and the
     * resolution API share one applier.
     *
     * @param  Builder<covariant Model>  $query
     * @return Builder<covariant Model>
     */
    abstract public function apply(Builder $query, mixed $value): Builder;

    /**
     * Whether a records() array table can express this filter. A closure-backed or
     * relationship-backed filter is Builder-bound, so a records() table declaring one is refused
     * rather than silently over-matching.
     */
    abstract public function supportsInMemory(): bool;

    /**
     * Whether apply() runs even when the filter is unset, receiving a null value. Only a ternary
     * with a custom blank branch opts in, as in v5.
     */
    public function appliesWhenAbsent(): bool
    {
        return false;
    }

    /**
     * The filter's wire object: presentation only, never a closure. The table adds the applied
     * value.
     *
     * @return array<string, mixed>
     */
    abstract public function toArray(): array;

    /**
     * The applied value in the field-keyed form the client writes back to the URL. Every filter
     * answers in one shape, so the client's URL writer needs no per-type knowledge: it writes
     * `filter[name][field]=value` per pair, and a list value one bracketed member per entry. A
     * value that is neither a scalar nor a list of them (a rule tree) rides nested, and the writer
     * recurses through it.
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
        // v5 derives from the name's first segment, where a field derives from its last.
        return $this->resolvedLabelOr(fn (): string => DerivedLabel::fromName(Str::before($this->name, '.')));
    }

    /**
     * The author's label, resolved once, or the filter's own default when none was set or a Closure
     * resolved to nothing usable.
     *
     * @param  Closure(): string  $default
     */
    protected function resolvedLabelOr(Closure $default): string
    {
        $label = $this->evaluate($this->label);

        return is_string($label) && $label !== '' ? $label : $default();
    }

    /**
     * The shared wire tail: the hasDefault marker rides any defaulted filter, so the client writes
     * the explicit-clear form instead of deleting the parameter, and a span other than the type's
     * default travels.
     *
     * @param  array<string, mixed>  $wire
     * @return array<string, mixed>
     */
    protected function withSharedWire(array $wire): array
    {
        // A schema's marker is written beside its nodes, which are not built twice.
        if (! $this->hasSchema() && $this->defaultValue() !== null) {
            $wire['hasDefault'] = true;
        }

        $placement = $this->evaluate($this->placement);

        if ($placement !== null) {
            $wire['placement'] = match (true) {
                $placement instanceof TableRegion => $placement->value,
                is_string($placement) => self::regionFrom($placement)->value,
                default => throw new InvalidArgumentException(sprintf('The placement() closure on the filter "%s" must resolve to a TableRegion, its value, or null, got %s.', $this->name, get_debug_type($placement))),
            };
        }

        $start = $this->evaluate($this->columnStart);

        if ($start !== null) {
            if (! is_int($start) && ! is_string($start) && ! is_array($start)) {
                throw new InvalidArgumentException(sprintf('The columnStart() closure on the filter "%s" must resolve to an integer, a string, a breakpoint array, or null, got %s.', $this->name, get_debug_type($start)));
            }

            $wire['columnStart'] = GridVocabulary::normalizeStart($start);
        }

        $span = $this->evaluate($this->columnSpan);

        if ($span === null) {
            return $wire;
        }

        if (! is_int($span) && ! is_string($span) && ! is_array($span)) {
            throw new InvalidArgumentException(sprintf('The columnSpan() closure on the filter "%s" must resolve to an integer, a string, a breakpoint array, or null, got %s.', $this->name, get_debug_type($span)));
        }

        $span = GridVocabulary::normalizeSpan($span);

        if ($span !== GridVocabulary::normalizeSpan($this->defaultColumnSpan())) {
            $wire['columnSpan'] = $span;
        }

        return $wire;
    }
}
