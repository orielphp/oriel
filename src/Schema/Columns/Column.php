<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Columns;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Columns\Concerns\CanAggregateRelatedModels;
use Oriel\Oriel\Schema\Columns\Concerns\CanBeSummarized;
use Oriel\Oriel\Schema\Columns\Contracts\Editable;
use Oriel\Oriel\Schema\Concerns\Configurable;
use Oriel\Oriel\Schema\Concerns\Display\CanFormatState;
use Oriel\Oriel\Schema\Concerns\Display\HasDisplayInteraction;
use Oriel\Oriel\Schema\Concerns\Display\HasDisplayLabel;
use Oriel\Oriel\Schema\Concerns\Display\HasDisplayPresentation;
use Oriel\Oriel\Schema\Concerns\Display\SerializesDisplayValue;
use Oriel\Oriel\Schema\Concerns\EvaluatesClosures;
use Oriel\Oriel\Schema\Concerns\ResolvesChrome;
use Oriel\Oriel\Schema\Support\FlexVocabulary;
use Oriel\Oriel\Schema\Support\SortExpression;

/**
 * The shared contract for a table column (ADR-0011, widened by the
 * ADR-0016 amendment for ADR-0017, and by ADR-0024 for display breadth): a
 * column is not a node, it serializes into the table node's `columns` array
 * and turns one raw cell value into its wire cell at serialization time.
 *
 * SINCE ADR-0036 E1 the DISPLAY half of a column lives in shared traits under
 * Schema/Concerns/Display, which an infolist Entry uses too. What stays here is
 * exactly what makes a column a column: the sort and search whitelists, the
 * column manager's toggle and pin, Split growth, summarizers, and the ADR-0033
 * row-anchor eligibility rule. An entry has none of those and inherits none of
 * them, which is the point of the split.
 *
 * Value formatting stays a single slot with last call wins (ADR-0017 D4, the
 * verified Filament v5 semantics). Decoration is separate (ADR-0024 D1) and
 * never folds into the formatted string: a cell stays a scalar by default and
 * becomes a structured object only when the column resolves a per record
 * decoration or is a non text type (ADR-0024 D2).
 */
abstract class Column
{
    use CanAggregateRelatedModels;
    use CanBeSummarized;
    use CanFormatState;
    use Configurable;
    use EvaluatesClosures;
    use HasDisplayInteraction;
    use HasDisplayLabel;
    use HasDisplayPresentation;
    use ResolvesChrome;
    use SerializesDisplayValue;

    /**
     * Whether the column is a permitted sort target. Public to read, but only
     * the fluent sortable() setter may write it: the ADR-0016 M2 convention is
     * that fluent setters stay the sole mutation API, expressed here through
     * asymmetric visibility rather than a retired isSortable() getter.
     */
    public protected(set) bool $sortable = false;

    /**
     * Whether the column participates in search AT ALL, global or individual
     * (ADR-0012 D2, widened by ADR-0051). This is the raw "is this column
     * searchable in some way" flag ResolvesRecordPaths' path-queryability guard
     * consults; isGloballySearchable() and isIndividuallySearchable() below are
     * the two gates that route it.
     */
    public protected(set) bool $searchable = false;

    /**
     * Whether a searchable() column rides the table's global search term
     * (ADR-0051 D1, v5's isGlobal parameter). True by default: searchable()
     * with no arguments is global, matching every table shipped before this.
     */
    private bool $globallySearchable = true;

    /**
     * Whether a searchable() column also renders its own per-column search
     * input (ADR-0051 D1, v5's isIndividual parameter, isSearchableByColumn()).
     * False by default: a plain searchable() column offers no individual input.
     */
    private bool $individuallySearchable = false;

    /**
     * The column's own search vocabulary (ADR-0051 D2, v5's searchColumns): a
     * list of attribute names, dot paths, or closures a search term is matched
     * against, OR'd together. Null means "just this column's own key", the
     * default every table shipped before this keeps. Never reaches the wire.
     *
     * @var list<string|Closure>|null
     */
    private ?array $searchTargets = null;

    /**
     * Fully replaces this column's default search clause (ADR-0051 D2, v5's
     * `query:` parameter). A request-time closure (ADR-0030's third closure
     * category): it runs at resolution, receiving `query` and `search`, and
     * never serializes.
     */
    private ?Closure $searchQuery = null;

    /**
     * The author's own definition of what ordering by this column means
     * (ADR-0045), or null for the plain `orderBy(key, direction)`. Public to read
     * for the same reason as sortable(): the table's query half consults it. It
     * never reaches the wire, because only the query cares how an order is
     * composed.
     */
    public protected(set) ?Closure $sortUsing = null;

    /**
     * Whether the author has DECLARED this key's head to be a JSON column
     * (ADR-0038 Q3). Public to read for the same reason as sortable(): the
     * table's query half consults it. It never reaches the wire, because only
     * the query cares which SQL a key compiles to.
     */
    public protected(set) bool $jsonPath = false;

    protected bool|Closure $toggleable = false;

    protected bool|Closure $toggledHiddenByDefault = false;

    protected bool|Closure $fixed = false;

    protected bool|Closure $grow = true;

    protected string|Closure|null $width = null;

    protected bool|Closure $wrapsHeader = false;

    protected string|Closure|null $headerTooltip = null;

    protected bool|Closure $clickDisabled = false;

    protected string|Closure|null $verticalAlignment = null;

    protected bool|Closure $hidden = false;

    protected bool|Closure $visible = true;

    /**
     * Whether the user may hide or show the column from the column manager
     * (ADR-0025). A computed public read: the raw state may be a Closure, this
     * is the evaluated column level answer the Table gates the manager on.
     */
    public bool $isToggleable {
        get => (bool) $this->evaluate($this->toggleable);
    }

    /**
     * Whether the column is pinned to the fixed block at the logical start edge
     * so it cannot be dragged (ADR-0025, table-level reorder amendment). A
     * computed public read: the raw state may be a Closure; this is the
     * evaluated answer the renderer pins on. Only meaningful once the table opts
     * into reorderableColumns(), where every column is reorderable unless fixed.
     */
    public bool $isFixed {
        get => (bool) $this->evaluate($this->fixed);
    }

    /**
     * The wire `type` discriminator (ADR-0024 D6): a computed public read, so it
     * is a get-only virtual property rather than stored state. Defaults to
     * `text` (omitted from the wire); a non text column overrides the hook.
     */
    public string $type {
        get => 'text';
    }

    protected function __construct(public readonly string $key) {}

    /** A column names its attribute `key` (ADR-0036 E1). */
    protected function stateKey(): string
    {
        return $this->key;
    }

    /** The noun a display closure injects this component under (ADR-0017 D4). */
    protected function selfInjectionName(): string
    {
        return 'column';
    }

    /**
     * Marks the column a permitted sort target. This is both the header
     * affordance and the ADR-0011 sort whitelist entry. Omitted from the wire
     * when false.
     *
     * `sortUsing:` states what ordering by THIS column means (ADR-0045). The
     * closure receives the resolved `direction` and returns a SortExpression; it
     * applies wherever this column is ordered by name, a reader's click or a
     * `defaultSort()` naming it, so a column sorts one way everywhere.
     *
     *     ->sortable(sortUsing: fn (string $direction): SortExpression => SortExpression::column('due_date')
     *         ->{$direction === 'desc' ? 'descending' : 'ascending'}()
     *         ->nullsLast())
     *
     * DIVERGENCE FROM v5, deliberate and recorded. Filament names this parameter
     * `query:` and hands the closure the Eloquent builder to mutate, discarding
     * whatever it returns (verified at v5.6.7). Oriel passes no builder and
     * requires an expression back, because a closure holding the builder is raw
     * SQL with extra steps and the bounded vocabulary is the point; the parameter
     * is named for what it does rather than for a query it never receives.
     */
    public function sortable(bool $condition = true, ?Closure $sortUsing = null): static
    {
        if ($sortUsing !== null && $condition === false) {
            throw new InvalidArgumentException(sprintf('The column [%s] passes sortUsing() while declaring itself not sortable, so the closure could never run. Drop one of the two.', $this->key));
        }

        $this->sortable = $condition;
        $this->sortUsing = $sortUsing;

        return $this;
    }

    /**
     * Resolves the column's own sort definition at a direction. Evaluated here
     * rather than in the table so the closure runs through the same injection
     * container every other closure on this column does.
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
     * Marks the column part of the table's search (ADR-0012 D2, widened by
     * ADR-0051 D1/D2). Like sortable(), this is both the affordance and the
     * search whitelist entry. The v5 signature and defaults, verified live at
     * v5.7.5 (`CanBeSearchable::searchable()`):
     *
     *  - A plain bool `$condition` (the default `true`) toggles search on this
     *    column, global by default (`$isGlobal` defaults true). Omitted from
     *    the wire when false, exactly as before ADR-0051.
     *  - An array or string `$condition` sets this column's own search
     *    TARGETS instead of its own key: attribute names, dot paths, or
     *    closures, OR'd together. A bare Closure `$condition` is shorthand for
     *    a single-target list holding that closure.
     *  - `$query:` fully REPLACES this column's default clause with a
     *    request-time closure (ADR-0030's third closure category: it runs at
     *    resolution, receiving `query` and `search`, and never serializes).
     *  - `$isIndividual` opts this column into its own per-column search input
     *    (v5's isSearchableByColumn()); `$isGlobal` (default true) is whether
     *    this column rides the table's global search term at all.
     *
     * Refused at construction when `$condition` is `false` but `$query` or
     * `$isIndividual` was still passed: neither could never run, so the call
     * names a contradiction rather than silently dropping one side.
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

    /**
     * Whether this column rides the table's global search term (ADR-0051 D1,
     * v5's isGloballySearchable()). The wire's `searchable` key.
     */
    public function isGloballySearchable(): bool
    {
        return $this->searchable && $this->globallySearchable;
    }

    /**
     * Whether this column renders its own per-column search input (ADR-0051
     * D1, v5's isIndividuallySearchable()). The wire's `individuallySearchable`
     * key, and the ADR-0011 D3 whitelist entry `column_search[key]` must match.
     */
    public function isIndividuallySearchable(): bool
    {
        return $this->searchable && $this->individuallySearchable;
    }

    /**
     * Whether this column declared its own search targets (ADR-0051 D2)
     * rather than falling back to its own key. The distinction matters only in
     * memory (ADR-0022 D2): the column's own key, dotted or not, has always
     * resolved through resolveArrayState(); an EXPLICITLY declared dotted
     * target has no model to tell a relationship from a JSON column without a
     * query() data source, so it fails loudly there instead of guessing.
     */
    public function hasExplicitSearchTargets(): bool
    {
        return $this->searchTargets !== null;
    }

    /**
     * This column's search vocabulary: the author's own list, or its own key
     * when none was declared (ADR-0051 D2).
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
     * Declares that this dot path's head is a JSON column, so the path compiles
     * to the arrow form for sorting and searching regardless of how the model
     * casts it (ADR-0038 Q3). Contract over sniffing: the default stays the cast
     * inference (ADR-0035 amendment DB2), which cannot see a class cast at all,
     * because `Model::hasCast()` compares those by class string. `AsArrayObject`,
     * `AsCollection`, and every application `Castable` were therefore refused
     * while being perfectly good JSON, and no widening of the cast-name list
     * could have changed that.
     *
     * It declares a CAST, not a shape: a relation path stays refused, because a
     * relation needs a join strategy rather than a JSON path, and summarizing any
     * path stays refused too. A plain bool rather than a Closure, because this is
     * consulted while composing SQL rather than while serializing props.
     */
    public function jsonPath(bool $condition = true): static
    {
        if ($condition && ! str_contains($this->key, '.')) {
            throw new InvalidArgumentException(sprintf('The column "%s" has no path, so jsonPath() has nothing to compile. It declares that a DOT PATH\'s head is a JSON column, as in TextColumn::make(\'%s.title\')->jsonPath().', $this->key, $this->key));
        }

        $this->jsonPath = $condition;

        return $this;
    }

    /**
     * Lets the user hide or show this column from the column manager (ADR-0025),
     * mirroring Filament: the optional second argument also sets whether the
     * column starts hidden. Omitted from the wire when false.
     */
    public function toggleable(bool|Closure $condition = true, bool|Closure $isToggledHiddenByDefault = false): static
    {
        $this->toggleable = $condition;
        $this->toggledHiddenByDefault = $isToggledHiddenByDefault;

        return $this;
    }

    /**
     * Makes a toggleable column start hidden, revealed from the manager
     * (ADR-0025). Meaningful only alongside toggleable(); omitted otherwise.
     */
    public function toggledHiddenByDefault(bool|Closure $condition = true): static
    {
        $this->toggledHiddenByDefault = $condition;

        return $this;
    }

    /**
     * Pins the column to the fixed block at the logical start edge so it cannot
     * be dragged once the table opts into reorderableColumns() (ADR-0025,
     * table-level reorder amendment). Columns are reorderable by default when the
     * table is reorderable; this is the per column opt out. A whole app can pin a
     * column type through configureUsing(). Omitted from the wire when false (the
     * reorderable default).
     */
    public function fixed(bool|Closure $condition = true): static
    {
        $this->fixed = $condition;

        return $this;
    }

    /**
     * Whether the column fills the free space beside its siblings inside a
     * layout Split (ADR-0034 L1), Filament v5's Column-level CanGrow. Growing
     * is the default, matching v5's canGrow(bool $default = true), so only
     * grow(false) reaches the wire per canonical form and no pre-ADR-0034
     * fixture changes.
     *
     * Outside a Split the flag is inert and the renderer emits no growth class
     * for it. That is the documented inertness ADR-0028 L2 already established
     * for columnSpan() inside a Flex, and it is why this can live on the base
     * without meaning anything in a headed table.
     */
    public function grow(bool|Closure $condition = true): static
    {
        $this->grow = $condition;

        return $this;
    }

    /**
     * The AUTHOR's own condition on whether this column exists at all
     * (ADR-0082), v5's `hidden()`. A different question from `toggleable()`,
     * which is the READER's column manager (ADR-0025) and v5's own separate
     * `isToggledHidden()` flag: one is a preference the reader may change back,
     * the other is the author saying this table does not have this column on
     * this request.
     *
     * RESOLVED ONCE PER REQUEST, at serialization, with no record. A column is
     * declared once for the whole table, so a per-RECORD condition is a
     * different capability (the one `hiddenForRecord()` answers on an action)
     * and is not what v5 offers here either.
     */
    public function hidden(bool|Closure $condition = true): static
    {
        $this->hidden = $condition;

        return $this;
    }

    /** The inverse of hidden(), as v5 pairs them. */
    public function visible(bool|Closure $condition = true): static
    {
        $this->visible = $condition;

        return $this;
    }

    /**
     * v5's own resolution order, one for one: hidden() wins outright, and
     * visible() is consulted only when it did not (`CanBeHidden::isHidden()`,
     * v5.8.2).
     */
    public function isHidden(): bool
    {
        if ((bool) $this->evaluate($this->hidden)) {
            return true;
        }

        return ! (bool) $this->evaluate($this->visible);
    }

    /**
     * A CSS width for the column, passed through verbatim exactly as v5 passes
     * it into the header cell's inline `style` (`index.blade.php:1797-1799`,
     * v5.8.2). It rides the `<th>` rather than the body cells for the same
     * reason it does there: a table column's width is decided once by its
     * header, and repeating it on every cell would be the same declaration many
     * times over.
     *
     * The key name, the verbatim-CSS semantic and the omit-when-unset shape are
     * the ones `HasTableColumnHeading::width()` already ships for a repeater's
     * table presentation (ADR-0064). This is a THIRD consumer of that
     * vocabulary rather than a new one, and the two classes stay separate
     * because a table column and a repeater's column heading share no base.
     */
    public function width(string|Closure|null $width): static
    {
        $this->width = $width;

        return $this;
    }

    /**
     * Lets the HEADING wrap. v5's headings are `whitespace-nowrap` by default
     * and this is the opt-out (`CanWrapHeader`, read at
     * `index.blade.php:1791`), so the flag rides the wire only when set.
     *
     * Deliberately separate from `wrap()`, which is the CELL's own opt-out.
     * v5 keeps them apart too, and Oriel's renderer used to derive the header's
     * wrapping from the cell's because its header classes were literally the
     * cell's; that is corrected with this member rather than preserved.
     */
    public function wrapHeader(bool|Closure $condition = true): static
    {
        $this->wrapsHeader = $condition;

        return $this;
    }

    /**
     * A hover tooltip on the column HEADING, v5's `headerTooltip()`, which it
     * keeps as its own property beside the cell `tooltip()` this class already
     * ships (`Columns/Concerns/HasTooltip.php:30-40`, v5.8.2). The two name
     * different things: one explains the value, the other explains the column.
     *
     * A static string only. The cell tooltip splits static from Closure because
     * a Closure one is per record; a heading has no record to resolve against,
     * so a Closure here resolves once at serialization like every other
     * heading-scoped value.
     */
    public function headerTooltip(string|Closure|null $tooltip): static
    {
        $this->headerTooltip = $tooltip;

        return $this;
    }

    /**
     * Stops the cell being clickable, v5's `disabledClick()`. It takes away
     * BOTH the column's own url()/action() wrapper and the table's recordUrl()
     * row anchor, which is v5's own scope rather than a widening: its row
     * template folds the record url into the same guard
     * (`index.blade.php:2334-2340`, where `$isColumnClickDisabled` decides the
     * wrapper tag for `$columnUrl` and `$recordUrl` alike).
     *
     * That is why it is expressed as a fifth disqualifier on
     * isRecordLinkEligible() rather than as a renderer-only flag: the eligible
     * set is what the renderer places the row anchor from, so a column that
     * refuses clicks has to leave that set on the server, where the declared
     * shape is known.
     */
    public function disabledClick(bool|Closure $condition = true): static
    {
        $this->clickDisabled = $condition;

        return $this;
    }

    /**
     * How the cell's content sits on the cross axis, v5's `verticalAlignment()`
     * (`Support/Concerns/HasVerticalAlignment.php`, applied to the CELL at
     * `Columns/Column.php:197-204`, v5.8.2, whose `VerticalAlignment` enum
     * carries exactly start, center and end).
     *
     * The vocabulary is `FlexVocabulary`'s, which is v5's own three cases and
     * already normalises the two writing-direction aliases, so `alignLeft()`
     * spelling folds here as it does on a Flex. Center is the default a table
     * cell already draws, so it is the value omitted from the wire, exactly as
     * `alignment()` omits `start`.
     */
    public function verticalAlignment(string|Closure $alignment): static
    {
        $this->verticalAlignment = is_string($alignment)
            ? FlexVocabulary::normalizeVerticalAlignment($alignment)
            : $alignment;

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
     * Whether the column may carry the table's recordUrl() row anchor
     * (ADR-0033 L1). One rule: nothing interactive may sit inside the row's
     * <a>. A cell url would nest an anchor, a cell action would nest a button,
     * and an editable column renders a control.
     *
     * A non-text DISPLAY column is deliberately still eligible. An image or an
     * icon inside an anchor is valid HTML, and ADR-0017 D5's amendment already
     * settled that such a column carries the link when a table declares no text
     * column; only interactivity nests illegally. Which eligible column wins
     * (text preferred, first otherwise) stays a renderer decision, because
     * hiding or reordering a column through the column manager moves the
     * anchor and the server never sees that.
     *
     * TABLE-ONLY, and it stays on Column rather than moving to the shared
     * display traits (ADR-0036 E1): an infolist has no row anchor, so an entry
     * has nothing to be eligible for.
     */
    /**
     * Whether the author has taken the cell's click away (v5's
     * `isClickDisabled()`). Evaluated here rather than read raw because the
     * flag may be a Closure and two callers need the same answer: the eligible
     * set below and the wire key.
     */
    public function isClickDisabled(): bool
    {
        return (bool) $this->evaluate($this->clickDisabled);
    }

    public function isRecordLinkEligible(): bool
    {
        return ! $this->isClickDisabled()
            && ! $this->hasCellUrl()
            && ! $this->hasCellAction()
            && ! $this->isCopyableDisplay()
            && ! $this instanceof Editable;
    }

    /**
     * The column's wire object in canonical form: label is always present
     * (derived from the key when unset, the ADR-0014 precedent), sortable and
     * searchable are omitted when false, type when text, and each display key
     * when unset or at its default (ADR-0024 D2). Subclasses call parent then
     * append their own static display config.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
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

        // Center is what a table cell already draws, so it is the value that
        // carries no wire key, exactly as `start` carries none for alignment().
        $verticalAlignment = $this->evaluate($this->verticalAlignment);

        if (is_string($verticalAlignment) && $verticalAlignment !== 'center') {
            $column['verticalAlignment'] = FlexVocabulary::normalizeVerticalAlignment($verticalAlignment);
        }

        // Growing is the default (ADR-0034 L1), so only the opt-out is worth a
        // wire key and every pre-ADR-0034 fixture stays byte identical.
        if (! (bool) $this->evaluate($this->grow)) {
            $column['grow'] = false;
        }

        // A static cell url rides the column definition; a Closure one is per
        // record and rides the cell instead (cellDecoration), the same split
        // tooltip() uses. urlInNewTab is column wide either way.
        //
        // The urlPerRecord marker exists because the renderer resolves anchor
        // precedence client side: hiding or reordering a column through the
        // column manager moves the row anchor (ADR-0025 interplay). A
        // per-record url emits nothing at column level, so without the marker
        // the renderer could not tell the column claims its own anchor, and
        // would hand it the row link on top of its own cell link, which is the
        // nested anchor ADR-0033 L1 exists to make impossible. The flag says
        // "cells here may carry a url", never the url itself.
        $column += $this->displayInteractionProps();

        return $column;
    }
}
