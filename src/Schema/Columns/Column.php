<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Columns;

use Closure;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Columns\Concerns\CanBeSummarized;
use Oriel\Oriel\Schema\Columns\Contracts\Editable;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Concerns\Configurable;
use Oriel\Oriel\Schema\Concerns\EvaluatesClosures;
use Oriel\Oriel\Schema\Enums\Alignment;
use Oriel\Oriel\Schema\Support\PlaceholderScope;

/**
 * The shared contract for a table column (ADR-0011, widened by the
 * ADR-0016 amendment for ADR-0017, and by ADR-0024 for display breadth): a
 * column is not a node, it serializes into the table node's `columns` array
 * and turns one raw cell value into its wire cell at serialization time.
 *
 * Value formatting (formatStateUsing and its sugar) stays a single slot with
 * last call wins (ADR-0017 D4, the verified Filament v5 semantics). Decoration
 * is separate (ADR-0024 D1) and never folds into the formatted string: a cell
 * stays a scalar by default and becomes a structured object only when the
 * column resolves a per record decoration or is a non text type (ADR-0024 D2).
 */
abstract class Column
{
    use CanBeSummarized;
    use Configurable;
    use EvaluatesClosures;

    protected ?string $label = null;

    /**
     * Whether the column is a permitted sort target. Public to read, but only
     * the fluent sortable() setter may write it: the ADR-0016 M2 convention is
     * that fluent setters stay the sole mutation API, expressed here through
     * asymmetric visibility rather than a retired isSortable() getter.
     */
    public protected(set) bool $sortable = false;

    /** Whether the column is part of the table's global search (ADR-0012 D2). */
    public protected(set) bool $searchable = false;

    protected ?Closure $formatStateUsing = null;

    protected Alignment|Closure|null $alignment = null;

    protected bool|Closure $wrap = false;

    protected string|Closure|null $tooltip = null;

    protected bool|Closure $toggleable = false;

    protected bool|Closure $toggledHiddenByDefault = false;

    protected bool|Closure $fixed = false;

    protected bool|Closure $grow = true;

    protected string|Closure|null $url = null;

    protected bool|Closure $openUrlInNewTab = false;

    protected ?Action $action = null;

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

    public function label(string $label): static
    {
        $this->label = $label;

        return $this;
    }

    /**
     * The header label, derived from the key when label() was never called
     * (ADR-0024 amendment): the exact Filament v5 column transform, sentence
     * case with the v5 dot-segment chain, so an unlabeled column headers as a
     * Filament user would see it. Always present on the wire, per the
     * ADR-0014 always-present-derived-defaults precedent.
     */
    public function getLabel(): string
    {
        return $this->label ?? (string) Str::of($this->key)
            ->beforeLast('.')
            ->afterLast('.')
            ->kebab()
            ->replace(['-', '_'], ' ')
            ->ucfirst();
    }

    /**
     * Marks the column a permitted sort target. This is both the header
     * affordance and the ADR-0011 sort whitelist entry. Omitted from the wire
     * when false.
     */
    public function sortable(bool $condition = true): static
    {
        $this->sortable = $condition;

        return $this;
    }

    /**
     * Marks the column part of the table's global search (ADR-0012 D2). Like
     * sortable(), this is both the affordance and the search whitelist entry:
     * the query matches only against columns marked searchable(). Omitted from
     * the wire when false.
     */
    public function searchable(bool $condition = true): static
    {
        $this->searchable = $condition;

        return $this;
    }

    /**
     * Aligns the cell content (ADR-0024 D4). A column wide presentation the
     * renderer applies to every cell, resolved once at serialization with no
     * record, so a closure here is column level rather than per row. `start`
     * is the default and is omitted from the wire.
     */
    public function alignment(Alignment|string|Closure|null $alignment): static
    {
        if (is_string($alignment)) {
            $alignment = Alignment::tryFrom($alignment) ?? throw new InvalidArgumentException(sprintf(
                'Column alignment must be one of %s, got "%s".',
                implode(', ', array_map(static fn (Alignment $case): string => $case->value, Alignment::cases())),
                $alignment,
            ));
        }

        $this->alignment = $alignment;

        return $this;
    }

    public function alignStart(): static
    {
        return $this->alignment(Alignment::Start);
    }

    public function alignCenter(): static
    {
        return $this->alignment(Alignment::Center);
    }

    public function alignEnd(): static
    {
        return $this->alignment(Alignment::End);
    }

    /**
     * Lets the cell content wrap onto multiple lines instead of the default
     * single line (ADR-0024 D4). Column wide, omitted from the wire when false.
     */
    public function wrap(bool|Closure $condition = true): static
    {
        $this->wrap = $condition;

        return $this;
    }

    /**
     * A hover tooltip on the cell (ADR-0024 D4). A static string is column wide
     * and rides the column definition; a closure is per record and rides the
     * cell, evaluated with `state`, `record`, and `column`. Rendered through
     * the native title attribute in v1.
     */
    public function tooltip(string|Closure|null $tooltip): static
    {
        $this->tooltip = $tooltip;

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
     * A per-cell link (ADR-0033 L1), Filament v5's Column::url(). A static
     * string is column wide; a Closure is per record, evaluated with `state`,
     * `record`, and `column`, and rides the cell rather than the column
     * definition. The url may carry the {key} placeholder, substituted per row
     * exactly as a row action's is.
     *
     * ANCHOR PRECEDENCE (L1). A column carrying its own url() wins for its own
     * cell, and the table's recordUrl() row link hops to the next eligible
     * column: one that is visible, plain text, not editable, and carries no
     * url() of its own. When no eligible column remains, no row anchor renders
     * at all and the guarded row click still navigates. This is a deliberate
     * divergence from Filament v5, which emits BOTH the row anchor and the
     * cell anchor and so produces nested <a> elements, which HTML5 forbids;
     * v5 mitigates the click handling rather than the nesting. Oriel makes the
     * nesting structurally impossible instead.
     */
    public function url(string|Closure|null $url, bool|Closure $shouldOpenInNewTab = false): static
    {
        if (is_string($url)) {
            PlaceholderScope::Row->assert($url);
        }

        $this->url = $url;
        $this->openUrlInNewTab = $shouldOpenInNewTab;

        $this->guardExclusiveCellBehaviour();

        return $this;
    }

    public function openUrlInNewTab(bool|Closure $condition = true): static
    {
        $this->openUrlInNewTab = $condition;

        return $this;
    }

    /**
     * A per-cell action (ADR-0033 L2): the cell becomes the trigger for a full
     * ADR-0008 Action node, so a cell action inherits confirmation hoisting
     * (ADR-0015) and modal opening (ADR-0018) with no separate vocabulary. The
     * action's url or action may carry only {key}, validated here at
     * construction exactly as a row action's is.
     *
     * The action's label is not rendered in the cell (the cell's own value is);
     * it becomes the trigger's accessible name, since a cell value alone is
     * often not a usable name for a control.
     */
    public function action(Action $action): static
    {
        foreach ($action->placeholderCandidates() as $candidate) {
            PlaceholderScope::Row->assert($candidate);
        }

        $action->placeholderScope(PlaceholderScope::Row);

        $this->action = $action;

        $this->guardExclusiveCellBehaviour();

        return $this;
    }

    /**
     * A cell does one thing when clicked (ADR-0033 L2). Filament v5 permits
     * both url() and action() on a column and then silently drops the action,
     * because its wrapper-tag match checks the url first; Oriel rejects the
     * combination at construction rather than discarding something the author
     * explicitly wrote.
     */
    protected function guardExclusiveCellBehaviour(): void
    {
        if ($this->url !== null && $this->action !== null) {
            throw new InvalidArgumentException(sprintf(
                'The column "%s" sets both url() and action(); a cell does one or the other.',
                $this->key,
            ));
        }
    }

    /** Whether the column declares its own cell link (ADR-0033 L1). */
    public function hasCellUrl(): bool
    {
        return $this->url !== null;
    }

    /** Whether the column declares its own cell action (ADR-0033 L2). */
    public function hasCellAction(): bool
    {
        return $this->action !== null;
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
     */
    public function isRecordLinkEligible(): bool
    {
        return ! $this->hasCellUrl() && ! $this->hasCellAction() && ! $this instanceof Editable;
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

        if ($this->searchable) {
            $column['searchable'] = true;
        }

        if ($this->type !== 'text') {
            $column['type'] = $this->type;
        }

        $alignment = $this->alignment instanceof Closure ? $this->evaluate($this->alignment) : $this->alignment;

        if ($alignment instanceof Alignment) {
            $alignment = $alignment->value;
        }

        if (is_string($alignment) && $alignment !== 'start') {
            $column['align'] = $alignment;
        }

        if ((bool) $this->evaluate($this->wrap)) {
            $column['wrap'] = true;
        }

        if (! ($this->tooltip instanceof Closure) && $this->tooltip !== null) {
            $column['tooltip'] = $this->tooltip;
        }

        if ($this->isToggleable) {
            $column['toggleable'] = true;

            if ((bool) $this->evaluate($this->toggledHiddenByDefault)) {
                $column['toggledHiddenByDefault'] = true;
            }
        }

        if ($this->isFixed) {
            $column['fixed'] = true;
        }

        // Growing is the default (ADR-0034 L1), so only the opt-out is worth a
        // wire key and every pre-ADR-0034 fixture stays byte identical.
        if (! (bool) $this->evaluate($this->grow)) {
            $column['grow'] = false;
        }

        // A static cell url rides the column definition; a Closure one is per
        // record and rides the cell instead (cellDecoration), the same split
        // tooltip() uses. urlInNewTab is column wide either way.
        if ($this->url instanceof Closure) {
            // The renderer resolves anchor precedence client side, because
            // hiding or reordering a column through the column manager moves
            // the row anchor (ADR-0025 interplay). A per-record url emits
            // nothing at column level, so without this marker the renderer
            // could not tell the column claims its own anchor, and would hand
            // it the row link on top of its own cell link: the nested anchor
            // L1 exists to make impossible. The flag says "cells here may
            // carry a url", never the url itself.
            $column['urlPerRecord'] = true;
        } elseif ($this->url !== null) {
            $column['url'] = $this->url;
        }

        if ($this->url !== null && (bool) $this->evaluate($this->openUrlInNewTab)) {
            $column['urlInNewTab'] = true;
        }

        if ($this->action !== null && $this->action->isVisible()) {
            $column['action'] = $this->action->toNode();
        }

        return $column;
    }

    /**
     * Installs the closure that turns a raw cell value into its display
     * value (ADR-0017 D4), evaluated with `state`, `record` (a Model on the
     * query() path, an array on the records() path), and `column`. Calling
     * this, or any formatter built on top of it such as TextColumn::date(),
     * overwrites whichever was installed before: there is one slot, and the
     * most recently called formatter wins, matching Filament.
     */
    public function formatStateUsing(Closure $callback): static
    {
        $this->formatStateUsing = $callback;

        return $this;
    }

    /**
     * Turns a raw cell value into its display value. A column with no
     * formatter installed passes the value through unchanged.
     */
    public function format(mixed $value, mixed $record = null): mixed
    {
        if ($this->formatStateUsing === null) {
            return $value;
        }

        return $this->evaluate($this->formatStateUsing, [
            'state' => $value,
            'record' => $record,
            'column' => $this,
        ]);
    }

    /**
     * The column's cell on the wire (ADR-0024 D2). The default is the formatted
     * value as a scalar; when the column resolves a per record decoration the
     * cell becomes `{ value, ...decoration }`, the decoration keys omitted when
     * they resolve to null. A non text column overrides this to emit its own
     * shape.
     */
    public function serializeCell(mixed $value, mixed $record = null): mixed
    {
        $formatted = $this->format($value, $record);
        $decoration = $this->cellDecoration($value, $record);

        if ($decoration === []) {
            return $formatted;
        }

        return ['value' => $formatted] + $decoration;
    }

    /**
     * The per record decoration for a cell, evaluated from the raw state. The
     * base contributes a closure tooltip; a subclass appends its own record
     * aware keys. A static decoration is not here, it rides the column
     * definition instead (toArray), so the cell stays a scalar.
     *
     * @return array<string, mixed>
     */
    protected function cellDecoration(mixed $value, mixed $record): array
    {
        $decoration = [];

        if ($this->tooltip instanceof Closure) {
            $tooltip = $this->stringOrNull($this->evaluateForRecord($this->tooltip, $value, $record));

            if ($tooltip !== null) {
                $decoration['tooltip'] = $tooltip;
            }
        }

        // A per-record cell url (ADR-0033 L1). A Closure resolving to null for
        // this row simply omits the key, so that one cell renders unlinked
        // while its siblings link, exactly as a Closure tooltip does.
        if ($this->url instanceof Closure) {
            $url = $this->stringOrNull($this->evaluateForRecord($this->url, $value, $record));

            if ($url !== null) {
                $decoration['url'] = $url;
            }
        }

        return $decoration;
    }

    /**
     * Evaluates a per record closure with the standard column injection set
     * (ADR-0017): `state` (the raw cell value), `record`, and `column`.
     */
    protected function evaluateForRecord(Closure $callback, mixed $value, mixed $record): mixed
    {
        return $this->evaluate($callback, [
            'state' => $value,
            'record' => $record,
            'column' => $this,
        ]);
    }

    /**
     * Narrows a resolved decoration value to a string or null. A decoration
     * (color, tooltip, icon, alt) is expected to resolve to a string; a scalar
     * number is stringified, and anything else (array, object, bool) is treated
     * as absent rather than cast blindly.
     */
    protected function stringOrNull(mixed $value): ?string
    {
        return match (true) {
            is_string($value) => $value,
            is_int($value), is_float($value) => (string) $value,
            default => null,
        };
    }
}
