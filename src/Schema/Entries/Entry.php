<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Entries;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Concerns\Display\CanFormatState;
use Oriel\Oriel\Schema\Concerns\Display\HasDisplayInteraction;
use Oriel\Oriel\Schema\Concerns\Display\HasDisplayLabel;
use Oriel\Oriel\Schema\Concerns\Display\HasDisplayPresentation;
use Oriel\Oriel\Schema\Concerns\Display\ResolvesDisplayState;
use Oriel\Oriel\Schema\Concerns\Display\SerializesDisplayValue;
use Oriel\Oriel\Schema\Concerns\HasExtraContent;
use RuntimeException;

/**
 * An infolist entry: a column outside a table (ADR-0036 E1).
 *
 * An Entry extends Component, exactly as Filament v5's Entry extends the same
 * base a form Field does. That inheritance is load bearing rather than
 * cosmetic. Oriel's Column is deliberately NOT a Component (ADR-0017 rejected
 * D1 on that ground), and columnSpan(), columnStart(), columnOrder(),
 * visible(), hidden(), key(), and node serialization all live on Component.
 * Extending it means an entry drops into a Grid, Section, Fieldset, or Tab with
 * no special-casing at all: the renderer's grid context wraps any child by
 * reading its columnSpan prop, with no awareness of the child's type.
 *
 * The DISPLAY surface is SHARED with Column through the traits below rather
 * than duplicated. Filament v5 duplicates it (HasColor, HasIcon,
 * CanFormatState, HasTooltip, CanOpenUrl each exist twice, once under
 * Infolists and once under Tables), and this record deliberately does not,
 * because a duplicated display surface means every later fix either lands
 * twice or lands once and silently diverges.
 *
 * An entry inherits NONE of the table-only surface: no sortable(), no
 * searchable(), no toggleable(), no fixed(), no grow(), no summarizers, no
 * inline editing, and no row-anchor eligibility. There is no table to sort and
 * no row to anchor.
 *
 * THE NO-LEAK PROPERTY (E5). An entry serializes a RESOLVED value. The record
 * never crosses the wire, and neither does the attribute name, since the value
 * is already resolved and no renderer needs it. An infolist therefore ships
 * exactly what its entries display and nothing else: an attribute no entry
 * names cannot appear in the envelope. This is the ADR-0011 D3 row whitelist
 * arrived at from the other direction.
 */
abstract class Entry extends Component
{
    use CanFormatState;
    use HasDisplayInteraction;
    use HasDisplayLabel;
    use HasDisplayPresentation;
    use HasExtraContent;
    use ResolvesDisplayState;
    use SerializesDisplayValue;

    /**
     * The attribute this entry reads. Held as plain state, NOT as a prop:
     * a Field puts its name on the wire because the form binds state to it,
     * and an entry has nothing to bind, so the name stays server side.
     */
    protected string $name = '';

    protected mixed $record = null;

    protected bool $hasRecord = false;

    protected string|Closure|null $placeholder = null;

    protected bool|Closure $hiddenLabel = false;

    /**
     * The name is the essential argument and comes first, Filament-style
     * (TextEntry::make('email')), naming the attribute to read off the record.
     */
    public static function make(?string $name = null): static
    {
        if ($name === null || $name === '') {
            throw new InvalidArgumentException('An entry requires a non-empty name.');
        }

        $entry = static::instantiate();
        $entry->name = $name;
        $entry->configure();

        return $entry;
    }

    /**
     * Provides the record this entry resolves against. Called by the enclosing
     * Infolist at serialization, which walks its own subtree so an entry nested
     * inside a Grid inside a Section still receives it (ADR-0036 E2).
     */
    public function record(mixed $record): static
    {
        $this->record = $record;
        $this->hasRecord = true;

        return $this;
    }

    /**
     * The value shown when the resolved state is blank. v5-exact: optional, and
     * when it was never set nothing is rendered rather than a stand-in dash.
     */
    public function placeholder(string|Closure|null $placeholder): static
    {
        $this->placeholder = $placeholder;

        return $this;
    }

    /**
     * Author-supplied attributes on the entry's WRAPPER (ADR-0085), v5's
     * `extraEntryWrapperAttributes()`. RAW, per ADR-0083 D1.
     *
     * The entry-side twin of `Field::extraFieldWrapperAttributes()`, and it
     * lands for the same reason: `entries/OrielEntryFrame.vue` is the one
     * element every entry type draws through, so one bag reaches seven of them.
     *
     * @param  array<string, mixed>|Closure  $attributes
     */
    public function extraEntryWrapperAttributes(array|Closure $attributes, bool $merge = false): static
    {
        return $this->pushExtraAttributes('entryWrapper', $attributes, $merge);
    }

    /**
     * Hides the label VISUALLY, keeping it on the wire as the accessible name.
     * v5-exact in both name and semantics, re-verified against current v5
     * source rather than inherited: `hiddenLabel(bool|Closure $condition =
     * true)` lives on the shared Schemas `HasLabel` concern, and its wrapper
     * emits the label element with `fi-sr-only` rather than omitting it, so a
     * suppressed label still names its value for assistive technology.
     *
     * Its reason for existing is the repeatable: a RepeatableEntry renders its
     * item schema once per item, labels and all, so without suppression a
     * two-field repeatable prints both labels on every row. Deliberately
     * scoped to the entry family for now; v5 also carries it on form fields,
     * which stays filed rather than half-built.
     */
    public function hiddenLabel(bool|Closure $condition = true): static
    {
        $this->hiddenLabel = $condition;

        return $this;
    }

    /** An entry names its attribute `name`, matching v5's HasName. */
    protected function stateKey(): string
    {
        return $this->name;
    }

    /** The noun a display closure injects this component under (ADR-0017 D4). */
    protected function selfInjectionName(): string
    {
        return 'entry';
    }

    /**
     * The raw value off the record, before formatting or decoration.
     *
     * A missing record is a LOUD failure naming the entry (ADR-0036 E2).
     * Resolving null instead would render a detail page of blanks, which reads
     * as a data problem and is a wiring problem, and the two are expensive to
     * tell apart at a glance.
     */
    protected function resolveState(): mixed
    {
        if (! $this->hasRecord) {
            throw new RuntimeException(sprintf(
                'The entry "%s" has no record to resolve against. An entry reads its value from the record its Infolist provides, so it must sit inside an Infolist::make()->record($record) container.',
                $this->name,
            ));
        }

        return $this->resolveDisplayState($this->record, $this->name);
    }

    /**
     * An entry node's props are the display definition plus the RESOLVED value
     * (ADR-0036 E5), which is the same key set a Column emits minus the
     * table-only keys. That is what lets the renderer hand these props straight
     * to the cell component a table row already uses, with no adapter and no
     * fork: `value` carries a scalar by default and the ADR-0024 D2 structured
     * payload when the entry resolves a decoration, exactly as a row cell does.
     *
     * @return array<string, mixed>
     */
    protected function resolveProps(): array
    {
        $props = parent::resolveProps();

        $props['label'] = $this->getLabel();

        // ADR-0085. Emitted only when set, per ADR-0002 canonical form.
        $wrapper = $this->resolvedExtraAttributes('entryWrapper');

        if ($wrapper !== []) {
            $props['extraEntryWrapperAttributes'] = (object) $wrapper;
        }

        // Omitted until set, per ADR-0002 canonical form: the label itself is
        // always present, and this flag only says how to draw it.
        if ((bool) $this->evaluate($this->hiddenLabel)) {
            $props['hiddenLabel'] = true;
        }

        $props += $this->displayPresentationProps();
        $props += $this->displayInteractionProps();
        $props += $this->entryDisplayProps();

        $placeholder = $this->stringOrNull($this->evaluate($this->placeholder));

        if ($placeholder !== null) {
            $props['placeholder'] = $placeholder;
        }

        $state = $this->resolveState();

        $props['value'] = $this->serializeCell($state, $this->record);

        return $props;
    }

    /**
     * Static display configuration a subclass contributes (badge, colour,
     * limit, and so on). Separate from decoration, which is per record and
     * rides the resolved value.
     *
     * @return array<string, mixed>
     */
    protected function entryDisplayProps(): array
    {
        return [];
    }
}
