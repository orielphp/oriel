<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Columns;

use Closure;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Concerns\Configurable;
use Oriel\Oriel\Schema\Concerns\EvaluatesClosures;
use Oriel\Oriel\Schema\Enums\Alignment;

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
