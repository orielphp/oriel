<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Columns;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Columns\Concerns\CanAggregateRelatedModels;
use Oriel\Oriel\Schema\Columns\Concerns\CanBeHiddenResponsively;
use Oriel\Oriel\Schema\Columns\Concerns\CanBeSummarized;
use Oriel\Oriel\Schema\Columns\Concerns\HasFooter;
use Oriel\Oriel\Schema\Columns\Contracts\Editable;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Concerns\Configurable;
use Oriel\Oriel\Schema\Concerns\Display\CanFormatState;
use Oriel\Oriel\Schema\Concerns\Display\HasCellState;
use Oriel\Oriel\Schema\Concerns\Display\HasDisplayInteraction;
use Oriel\Oriel\Schema\Concerns\Display\HasDisplayLabel;
use Oriel\Oriel\Schema\Concerns\Display\HasDisplayPresentation;
use Oriel\Oriel\Schema\Concerns\Display\SerializesDisplayValue;
use Oriel\Oriel\Schema\Concerns\EvaluatesClosures;
use Oriel\Oriel\Schema\Concerns\HasExtraAttributes;
use Oriel\Oriel\Schema\Concerns\ResolvesChrome;
use Oriel\Oriel\Schema\Enums\VerticalAlignment;
use Oriel\Oriel\Schema\Support\FlexVocabulary;
use Oriel\Oriel\Schema\Support\SortExpression;
use Oriel\Oriel\Support\RequestMemo;

/**
 * The shared contract for a table column. A column is not a node: it serializes into the table
 * node's `columns` array and turns one raw cell value into its wire cell at serialization.
 *
 * The display half lives in shared traits under Schema/Concerns/Display, which an infolist Entry
 * uses too. What stays here makes a column a column: the sort and search whitelists, the column
 * manager's toggle and pin, Split growth, summarizers, and row-anchor eligibility.
 *
 * Value formatting is a single slot, last call wins, as in v5. Decoration never folds into the
 * formatted string: a cell stays a scalar unless the column resolves a per-record decoration or is
 * a non-text type.
 */
abstract class Column
{
    use CanAggregateRelatedModels;
    use CanBeHiddenResponsively;
    use CanBeSummarized;
    use CanFormatState;
    use Configurable;
    use EvaluatesClosures;
    use HasCellState;
    use HasDisplayInteraction;
    use HasDisplayLabel;
    use HasDisplayPresentation;
    use HasExtraAttributes;
    use HasFooter;
    use ResolvesChrome;
    use SerializesDisplayValue;

    /**
     * The sort condition as declared: a bool, or a Closure resolved with no record each time the
     * whitelist asks. Only the fluent sortable() setter writes it.
     */
    private bool|Closure $sortableCondition = false;

    /**
     * Whether the column is a permitted sort target: the header affordance and the sort whitelist
     * entry. A Closure condition is evaluated here, once per read and with no record, because a
     * column is declared once for the whole table.
     */
    public bool $sortable {
        get => (bool) $this->evaluate($this->sortableCondition);
    }

    /**
     * Whether the column takes part in search at all, global or individual: the flag
     * ResolvesRecordPaths' path-queryability guard reads. isGloballySearchable() and
     * isIndividuallySearchable() route it.
     */
    public protected(set) bool $searchable = false;

    /**
     * Whether a searchable() column rides the table's global search term. searchable() with no
     * arguments is global.
     */
    private bool $globallySearchable = true;

    /** Whether a searchable() column also renders its own search input. */
    private bool $individuallySearchable = false;

    /**
     * The column's own search targets: attribute names, dot paths or closures, OR'd together. Null
     * means the column's own key. Never reaches the wire.
     *
     * @var list<string|Closure>|null
     */
    private ?array $searchTargets = null;

    /**
     * Replaces this column's default search clause: a request-time closure receiving `query` and
     * `search`, never serialized.
     */
    private ?Closure $searchQuery = null;

    /**
     * The author's definition of ordering by this column, or null for a plain `orderBy(key,
     * direction)`. Read by the table's query half; never on the wire.
     */
    public protected(set) ?Closure $sortUsing = null;

    /**
     * The attributes ordering by this column orders by, in the author's written order. Null means
     * the column's own key. Read by the table's query half, which applies them in REVERSE as v5
     * does; never on the wire.
     *
     * @var list<string>|null
     */
    public protected(set) ?array $sortColumns = null;

    /**
     * Whether the author declared this key's head a JSON column. Read by the table's query half;
     * never on the wire.
     */
    public protected(set) bool $jsonPath = false;

    protected bool|Closure $toggleable = false;

    protected bool|Closure $toggledHiddenByDefault = false;

    protected bool|Closure $fixed = false;

    protected bool|Closure $rowHeader = false;

    protected bool|Closure $sticky = false;

    protected bool|Closure $grow = true;

    protected string|Closure|null $width = null;

    protected bool|Closure $wrapsHeader = false;

    protected string|Closure|null $headerTooltip = null;

    protected bool|Closure $clickDisabled = false;

    protected VerticalAlignment|string|Closure|null $verticalAlignment = null;

    protected bool|Closure $hidden = false;

    protected bool|Closure $visible = true;

    private ?RequestMemo $hiddenMemo = null;

    private ?ColumnGroup $group = null;

    /**
     * Whether the reader may hide or show the column from the column manager, evaluated from a
     * possibly Closure state.
     */
    public bool $isToggleable {
        get => (bool) $this->evaluate($this->toggleable);
    }

    /**
     * Whether the column is pinned to the fixed block at the logical start edge, so it cannot be
     * dragged, evaluated from a possibly Closure state. Meaningful only once the table opts into
     * reorderableColumns().
     */
    public bool $isFixed {
        get => (bool) $this->evaluate($this->fixed);
    }

    /** Whether the column's cells head their rows, evaluated from a possibly Closure state. */
    public bool $isRowHeader {
        get => (bool) $this->evaluate($this->rowHeader);
    }

    /** Whether the column stays in view sideways, evaluated from a possibly Closure state. */
    public bool $isSticky {
        get => (bool) $this->evaluate($this->sticky);
    }

    /** The wire `type` discriminator: `text` (omitted) unless a subclass overrides the hook. */
    public string $type {
        get => 'text';
    }

    protected function __construct(public readonly string $key)
    {
        if (in_array($key, Table::RESERVED_ROW_KEYS, true)) {
            throw new InvalidArgumentException(sprintf('The column key "%s" is one of the names a table row carries for itself (%s), so the cell would overwrite it. Pick another key and set the header text with label().', $key, implode(', ', Table::RESERVED_ROW_KEYS)));
        }
    }

    #[\Override]
    protected function stateKey(): string
    {
        return $this->key;
    }

    #[\Override]
    protected function selfInjectionName(): string
    {
        return 'column';
    }

    #[\Override]
    protected function stateOwnerName(): string
    {
        return $this->key;
    }

    /**
     * Marks the column a permitted sort target: the header affordance and the sort whitelist entry.
     *
     * A Closure is the condition, as in v5: it is evaluated with no record, once per read, so it
     * may ask for the request or the signed-in user but not for `$record`.
     *
     * An array names the attributes to order by instead of the column's own key and is applied in
     * REVERSE, as v5 does: `sortable(['last_name', 'first_name'])` orders by `first_name` and then
     * `last_name`, so the last entry is the primary. Each entry is an attribute or dot path on the
     * table's model, as a `searchable()` target is.
     *
     * `sortUsing:` states what ordering by this column means. The closure receives the resolved
     * `direction` and returns a SortExpression, and applies wherever the column is ordered by name,
     * a click or a `defaultSort()`.
     *
     *     ->sortable(sortUsing: fn (string $direction): SortExpression =>
     *         SortExpression::column('due_date')
     *             ->{$direction === 'desc' ? 'descending' : 'ascending'}()
     *             ->nullsLast())
     *
     * `sortUsing:` passes no builder and requires an expression back, because a closure holding the
     * builder is raw SQL with extra steps, and the bounded vocabulary is the point.
     *
     * @param  bool|array<array-key, string>|Closure  $condition
     */
    public function sortable(bool|array|Closure $condition = true, ?Closure $sortUsing = null): static
    {
        if ($sortUsing !== null && $condition === false) {
            throw new InvalidArgumentException(sprintf('The column [%s] passes sortUsing() while declaring itself not sortable, so the closure could never run. Drop one of the two.', $this->key));
        }

        if (is_array($condition)) {
            $this->sortColumns = $this->validatedSortColumns($condition, $sortUsing);
            $this->sortableCondition = true;
        } else {
            $this->sortColumns = null;
            $this->sortableCondition = $condition;
        }

        $this->sortUsing = $sortUsing;

        return $this;
    }

    /**
     * @param  array<array-key, string>  $columns
     * @return list<string>
     */
    private function validatedSortColumns(array $columns, ?Closure $sortUsing): array
    {
        if ($columns === []) {
            throw new InvalidArgumentException(sprintf('The column [%s] passes an empty sortable() list, so there is nothing to order by. Pass at least one attribute, or sortable() with no argument to order by the column\'s own key.', $this->key));
        }

        if ($sortUsing !== null) {
            throw new InvalidArgumentException(sprintf('The column [%s] passes both a sortable() list and sortUsing(), and the closure would replace the list, so the list could never run. Drop one of the two.', $this->key));
        }

        $list = array_values($columns);

        foreach ($list as $column) {
            if ($column === '') {
                throw new InvalidArgumentException(sprintf('The sortable() list on column [%s] names attributes, so no entry may be an empty string.', $this->key));
            }
        }

        if (count(array_unique($list)) !== count($list)) {
            throw new InvalidArgumentException(sprintf('The sortable() list on column [%s] orders each attribute once, and one is named twice.', $this->key));
        }

        return $list;
    }

    /**
     * Evaluated here rather than in the table so the closure runs through this column's injection
     * container.
     */
    public function resolveSortExpression(string $direction): SortExpression
    {
        $expression = $this->evaluate($this->sortUsing, ['direction' => $direction]);

        if (! $expression instanceof SortExpression) {
            throw new InvalidArgumentException(sprintf(
                'The sortUsing() closure on column [%s] must return a SortExpression, %s given. It states an ORDER rather than a query: build one with SortExpression::column() or SortExpression::coalesce(), and order in your table\'s base query instead if you need SQL the vocabulary refuses.',
                $this->key,
                get_debug_type($expression),
            ));
        }

        return $expression;
    }

    /**
     * Marks the column part of the table's search: the affordance and the search whitelist entry,
     * with v5's signature and defaults.
     *
     * A bool `$condition` toggles search, global by default. An array or string sets the column's
     * own search targets instead of its key (attribute names, dot paths or closures, OR'd); a bare
     * Closure is a one-target list. `$query:` replaces the default clause with a request-time
     * closure receiving `query` and `search`. `$isIndividual` adds a per-column search input;
     * `$isGlobal` is whether the column rides the global term.
     *
     * A `false` `$condition` with `$query` or `$isIndividual` is refused: neither could run, so
     * the call is a contradiction.
     *
     * @param  bool|array<string|Closure>|string|Closure  $condition
     */
    public function searchable(
        bool|array|string|Closure $condition = true,
        ?Closure $query = null,
        bool $isIndividual = false,
        bool $isGlobal = true,
    ): static {
        if ($condition === false && ($query !== null || $isIndividual)) {
            throw new InvalidArgumentException(sprintf('The column [%s] passes query() or isIndividual while declaring itself not searchable, so neither could never run. Drop one of the two.', $this->key));
        }

        if (is_bool($condition)) {
            $this->searchable = $condition;
            $this->searchTargets = null;
        } else {
            $this->searchable = true;
            $this->searchTargets = is_array($condition) ? array_values($condition) : [$condition];
        }

        $this->globallySearchable = $isGlobal;
        $this->individuallySearchable = $isIndividual;
        $this->searchQuery = $query;

        return $this;
    }

    /** The wire's `searchable` key. */
    public function isGloballySearchable(): bool
    {
        return $this->searchable && $this->globallySearchable;
    }

    /**
     * The wire's `individuallySearchable` key, which the `column_search[key]` whitelist entry must
     * match.
     */
    public function isIndividuallySearchable(): bool
    {
        return $this->searchable && $this->individuallySearchable;
    }

    /**
     * Whether the column declared its own search targets. It matters only in memory: the column's
     * own key has always resolved through resolveArrayState(), but an explicitly declared dotted
     * target has no model to tell a relationship from a JSON column without a query() source, so
     * it fails loudly there.
     */
    public function hasExplicitSearchTargets(): bool
    {
        return $this->searchTargets !== null;
    }

    /**
     * This column's search targets: the author's list, or its own key.
     *
     * @return list<string|Closure>
     */
    public function searchTargets(): array
    {
        return $this->searchTargets ?? [$this->key];
    }

    public function hasSearchQuery(): bool
    {
        return $this->searchQuery !== null;
    }

    public function searchQueryClosure(): ?Closure
    {
        return $this->searchQuery;
    }

    /**
     * Declares the head of each dot path this column queries a JSON column, its key's and its
     * `sortable([...])` attributes' alike, so the path compiles to the arrow form for sorting and
     * searching however the model casts it. The default is cast inference, which cannot see a
     * class cast (`Model::hasCast()` compares those by class string), so `AsArrayObject`,
     * `AsCollection` and every application `Castable` need this. A column keyed by a name that is
     * no attribute (a custom field drawn from `state()`) can so sort by the path its value lives
     * at.
     *
     * It declares a cast, not a shape: a relation path stays refused, since it needs a join rather
     * than a JSON path, and summarizing any path stays refused. A bool rather than a Closure,
     * because it is read while composing SQL. A column with no path to declare is refused when it
     * serializes, so the call may come before or after sortable().
     */
    public function jsonPath(bool $condition = true): static
    {
        $this->jsonPath = $condition;

        return $this;
    }

    /**
     * The dot paths this column puts in a query: its key and its sort attributes.
     *
     * @return list<string>
     */
    public function jsonPathTargets(): array
    {
        return array_values(array_filter(
            array_unique([$this->key, ...($this->sortColumns ?? [])]),
            static fn (string $path): bool => str_contains($path, '.'),
        ));
    }

    /** Refuses jsonPath() on a column that queries no path, which would declare nothing. */
    private function assertJsonPathHasTarget(): void
    {
        if ($this->jsonPath && $this->jsonPathTargets() === []) {
            throw new InvalidArgumentException(sprintf('The column "%s" has no path, so jsonPath() has nothing to compile. It declares that a DOT PATH\'s head is a JSON column, as in TextColumn::make(\'%s.title\')->jsonPath(), or in a sort attribute, as in ->sortable([\'values.title\'])->jsonPath().', $this->key, $this->key));
        }
    }

    /**
     * Lets the reader hide or show the column from the column manager, as in v5: the second
     * argument sets whether it starts hidden. Omitted from the wire when false.
     */
    public function toggleable(bool|Closure $condition = true, bool|Closure $isToggledHiddenByDefault = false): static
    {
        $this->toggleable = $condition;
        $this->toggledHiddenByDefault = $isToggledHiddenByDefault;

        return $this;
    }

    /** Makes a toggleable column start hidden. Meaningful only with toggleable(). */
    public function toggledHiddenByDefault(bool|Closure $condition = true): static
    {
        $this->toggledHiddenByDefault = $condition;

        return $this;
    }

    /**
     * Pins the column to the fixed block at the logical start edge, so it cannot be dragged once
     * the table opts into reorderableColumns(): the per-column opt-out, since every column of a
     * reorderable table is reorderable. An app can pin a column type through configureUsing().
     */
    public function fixed(bool|Closure $condition = true): static
    {
        $this->fixed = $condition;

        return $this;
    }

    /**
     * Marks the cell that names its row, so a screen reader announces it with every other cell of
     * the row. v5 has no equivalent.
     */
    public function rowHeader(bool|Closure $condition = true): static
    {
        $this->rowHeader = $condition;

        return $this;
    }

    /**
     * Keeps the column at the logical start edge while the table scrolls sideways. Presentation
     * only, unlike fixed(), which is about the reader's column order. v5 has no equivalent.
     */
    public function sticky(bool|Closure $condition = true): static
    {
        $this->sticky = $condition;

        return $this;
    }

    /**
     * Whether the column fills the free space beside its siblings inside a layout Split. Growing is
     * the default, as in v5, so only grow(false) reaches the wire. Outside a Split the flag is
     * inert, as columnSpan() is inside a Flex.
     */
    public function grow(bool|Closure $condition = true): static
    {
        $this->grow = $condition;

        return $this;
    }

    /**
     * The author's condition on whether this column exists at all. A different question from
     * `toggleable()`, the reader's column manager: one is a preference the reader may change back,
     * the other is the author saying this table has no such column on this request.
     *
     * Resolved once per request with no record, since a column is declared once for the whole
     * table; a per-record condition is a different capability, and v5 does not offer it here
     * either.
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

    /**
     * The group heading this column, written by the group as it hands its members to the table. A
     * table refuses a column carrying a group it was not declared inside.
     */
    public function group(?ColumnGroup $group): static
    {
        $this->group = $group;

        return $this;
    }

    public function getGroup(): ?ColumnGroup
    {
        return $this->group;
    }

    public function isToggledHiddenByDefault(): bool
    {
        return (bool) $this->evaluate($this->toggledHiddenByDefault);
    }

    /**
     * hidden() wins outright, and visible() is consulted only when it did not, as in v5.
     */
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

    /**
     * A CSS width, passed verbatim into the header cell's inline `style`, as v5 does. It rides the
     * `<th>` rather than every body cell, since a table column's width is decided once by its
     * header. The key, semantic and omit-when-unset shape match `HasTableColumnHeading::width()` on
     * a repeater's table presentation; the two stay separate because they share no base.
     */
    public function width(string|Closure|null $width): static
    {
        $this->width = $width;

        return $this;
    }

    /**
     * Lets the heading wrap. v5's headings are `whitespace-nowrap` by default and this is the
     * opt-out, so the flag rides the wire only when set. Separate from `wrap()`, the cell's own
     * opt-out, as in v5.
     */
    public function wrapHeader(bool|Closure $condition = true): static
    {
        $this->wrapsHeader = $condition;

        return $this;
    }

    /**
     * A hover tooltip on the column heading, beside the cell `tooltip()`: one explains the value,
     * the other the column. A heading has no record, so a Closure here resolves once at
     * serialization.
     */
    public function headerTooltip(string|Closure|null $tooltip): static
    {
        $this->headerTooltip = $tooltip;

        return $this;
    }

    /**
     * Stops the cell being clickable: it removes both the column's own url() or action() wrapper
     * and the table's recordUrl() row anchor, as v5's row template does. That is why it
     * disqualifies the column in isRecordLinkEligible() rather than being a renderer-only flag: the
     * eligible set is decided on the server, where the declared shape is known.
     */
    public function disabledClick(bool|Closure $condition = true): static
    {
        $this->clickDisabled = $condition;

        return $this;
    }

    /**
     * How the cell's content sits on the cross axis (start, center, end), as a `VerticalAlignment`
     * case or its string. The vocabulary is `FlexVocabulary`'s, which folds the writing-direction
     * aliases. Center is what a table cell already draws, so it is omitted from the wire, as
     * `alignment()` omits `start`.
     */
    public function verticalAlignment(VerticalAlignment|string|Closure $alignment): static
    {
        $this->verticalAlignment = $alignment instanceof Closure
            ? $alignment
            : FlexVocabulary::normalizeVerticalAlignment($alignment instanceof VerticalAlignment ? $alignment->value : $alignment);

        return $this;
    }

    public function verticallyAlignStart(): static
    {
        return $this->verticalAlignment('start');
    }

    public function verticallyAlignCenter(): static
    {
        return $this->verticalAlignment('center');
    }

    public function verticallyAlignEnd(): static
    {
        return $this->verticalAlignment('end');
    }

    /**
     * On the column's heading cell. A raw bag: names and values reach the cell verbatim. A table of
     * layout columns draws no heading, so it refuses the bag.
     *
     * @param  array<string, mixed>|Closure  $attributes
     */
    public function extraHeaderAttributes(array|Closure $attributes, bool $merge = false): static
    {
        return $this->pushExtraAttributes('header', $attributes, $merge);
    }

    /**
     * On the element that holds the column's content, inside the cell, where v5 binds its base bag.
     * Raw like the others. A closure that asks for the record or the state resolves once per row.
     *
     * @param  array<string, mixed>|Closure  $attributes
     */
    public function extraAttributes(array|Closure $attributes, bool $merge = false): static
    {
        return $this->pushExtraAttributes('content', $attributes, $merge);
    }

    /**
     * On the column's body cell. Raw like the header bag. A closure that asks for the record or the
     * state resolves once per row, as v5 evaluates it; any other resolves once.
     *
     * @param  array<string, mixed>|Closure  $attributes
     */
    public function extraCellAttributes(array|Closure $attributes, bool $merge = false): static
    {
        return $this->pushExtraAttributes('cell', $attributes, $merge);
    }

    /**
     * Whether the author declared a bag on the heading or the cell, which a layout table cannot
     * draw.
     */
    public function declaresCellChromeAttributes(): bool
    {
        return $this->hasExtraAttributeSlot('header') || $this->hasExtraAttributeSlot('cell');
    }

    /** @return array<string, mixed> */
    protected function evaluationBag(): array
    {
        return ['column' => $this];
    }

    /**
     * Evaluated, because the flag may be a Closure and both the eligible set and the wire key need
     * the answer.
     */
    public function isClickDisabled(): bool
    {
        return (bool) $this->evaluate($this->clickDisabled);
    }

    /**
     * Whether the column may carry the table's recordUrl() row anchor. Nothing interactive may sit
     * inside the row's <a>: a cell url would nest an anchor, a cell action a button, and an
     * editable column renders a control. A non-text display column stays eligible, since an image
     * or icon inside an anchor is valid HTML. Which eligible column wins (text first) is the
     * renderer's call, because the column manager moves the anchor without the server seeing it.
     */
    public function isRecordLinkEligible(): bool
    {
        return ! $this->isClickDisabled()
            && ! $this->hasCellUrl()
            && ! $this->hasCellAction()
            && ! $this->isCopyableDisplay()
            && ! $this instanceof Editable;
    }

    /**
     * The column's wire object in canonical form: label always present (derived from the key when
     * unset), sortable and searchable omitted when false, type when text, and each display key
     * when unset or default. Subclasses call parent, then append their own static display config.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $this->assertJsonPathHasTarget();

        $column = ['key' => $this->key, 'label' => $this->getLabel()];

        if ($this->sortable) {
            $column['sortable'] = true;
        }

        if ($this->isGloballySearchable()) {
            $column['searchable'] = true;
        }

        if ($this->isIndividuallySearchable()) {
            $column['individuallySearchable'] = true;
        }

        if ($this->type !== 'text') {
            $column['type'] = $this->type;
        }

        $column += $this->displayPresentationProps();

        if ($this->isToggleable) {
            $column['toggleable'] = true;

            if ((bool) $this->evaluate($this->toggledHiddenByDefault)) {
                $column['toggledHiddenByDefault'] = true;
            }
        }

        if ($this->isFixed) {
            $column['fixed'] = true;
        }

        if ($this->isRowHeader) {
            $column['rowHeader'] = true;
        }

        if ($this->isSticky) {
            $column['sticky'] = true;
        }

        $width = $this->evaluate($this->width);

        if (is_string($width) && $width !== '') {
            $column['width'] = $width;
        }

        if ((bool) $this->evaluate($this->wrapsHeader)) {
            $column['wrapHeader'] = true;
        }

        $headerTooltip = $this->evaluate($this->headerTooltip);

        if (is_string($headerTooltip) && $headerTooltip !== '') {
            $column['headerTooltip'] = $headerTooltip;
        }

        if ($this->isClickDisabled()) {
            $column['disabledClick'] = true;
        }

        $verticalAlignment = $this->evaluate($this->verticalAlignment);
        $verticalAlignment = $verticalAlignment instanceof VerticalAlignment ? $verticalAlignment->value : $verticalAlignment;

        if (is_string($verticalAlignment) && $verticalAlignment !== 'center') {
            $column['verticalAlignment'] = FlexVocabulary::normalizeVerticalAlignment($verticalAlignment);
        }

        if (! (bool) $this->evaluate($this->grow)) {
            $column['grow'] = false;
        }

        $column += $this->responsiveProps();

        foreach (['header' => 'extraHeaderAttributes', 'cell' => 'extraCellAttributes', 'input' => 'extraInputAttributes', 'content' => 'extraAttributes'] as $slot => $prop) {
            // The body cell and the control resolve per row when a closure reads the record, and
            // ride that row's cell value; the heading is one cell for every row.
            if ($slot !== 'header' && $this->extraAttributesReadRecord($slot)) {
                continue;
            }

            $this->refuseRecordReadingBag($slot, $slot);

            $attributes = $this->resolvedExtraAttributes($slot);

            if ($attributes !== []) {
                $column[$prop] = (object) $attributes;
            }
        }

        // A static cell url rides the column definition; a Closure one is per record and rides the
        // cell (cellDecoration), as tooltip() splits. urlInNewTab is column-wide either way.
        //
        // The urlPerRecord marker exists because the renderer places the row anchor client side,
        // where the column manager can hide or reorder columns. A per-record url emits nothing at
        // column level, so without the marker the renderer would hand the column the row link on
        // top of its own cell link, nesting anchors. The flag says cells may carry a url, never
        // the url itself.
        $column += $this->displayInteractionProps();

        if (($footer = $this->footerNodes()) !== []) {
            $column['footer'] = $footer;
        }

        return $column;
    }
}
