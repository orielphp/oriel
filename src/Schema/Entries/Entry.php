<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Entries;

use Closure;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Concerns\CanReceiveExtraAttributes;
use Oriel\Oriel\Schema\Concerns\Display\CanFormatState;
use Oriel\Oriel\Schema\Concerns\Display\HasCellState;
use Oriel\Oriel\Schema\Concerns\Display\HasDisplayInteraction;
use Oriel\Oriel\Schema\Concerns\Display\HasDisplayLabel;
use Oriel\Oriel\Schema\Concerns\Display\HasDisplayPresentation;
use Oriel\Oriel\Schema\Concerns\Display\ResolvesDisplayState;
use Oriel\Oriel\Schema\Concerns\Display\SerializesDisplayValue;
use Oriel\Oriel\Schema\Concerns\HasExtraContent;
use Oriel\Oriel\Schema\Concerns\HasInlineLabel;
use RuntimeException;

/**
 * An infolist entry: a column outside a table.
 *
 * An Entry extends Component, as v5's Entry extends the base a form Field does. Oriel's Column
 * is not a Component, and columnSpan(), columnStart(), columnOrder(), visible(), hidden(),
 * key() and node serialization all live on Component, so an entry drops into a Grid, Section,
 * Fieldset or Tab with no special-casing.
 *
 * The display surface is shared with Column through the traits below, so a fix lands once.
 *
 * An entry inherits none of the table-only surface: no sorting, searching, toggling, pinning,
 * growth, summarizers, inline editing or row-anchor eligibility.
 *
 * An entry serializes a resolved value. Neither the record nor the attribute name crosses the
 * wire, so an infolist ships exactly what its entries display: an attribute no entry names
 * cannot appear in the envelope.
 */
abstract class Entry extends Component
{
    use CanFormatState;
    use CanReceiveExtraAttributes;
    use HasCellState;
    use HasDisplayInteraction;
    use HasDisplayLabel;
    use HasDisplayPresentation;
    use HasExtraContent;
    use HasInlineLabel;
    use ResolvesDisplayState;
    use SerializesDisplayValue;

    /**
     * The attribute this entry reads, held as plain state rather than a prop: a Field puts its
     * name on the wire because the form binds state to it, and an entry has nothing to bind.
     */
    protected string $name = '';

    protected mixed $record = null;

    protected bool $hasRecord = false;

    protected string|Closure|null $placeholder = null;

    protected bool|Closure $hiddenLabel = false;

    /**
     * The name comes first, as in v5 (`TextEntry::make('email')`), naming the attribute to read off
     * the record.
     */
    #[\Override]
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
     * Provides the record this entry resolves against. Called by the enclosing Infolist at
     * serialization, which walks its subtree so an entry nested inside a Grid inside a Section
     * receives it too. An entry in a Form with no record of its own reads the form's.
     */
    public function record(mixed $record): static
    {
        $this->record = $record;
        $this->hasRecord = true;

        return $this;
    }

    /**
     * The value shown when the resolved state is blank. Optional, as in v5: when unset nothing
     * renders rather than a stand-in dash.
     */
    public function placeholder(string|Closure|null $placeholder): static
    {
        $this->placeholder = $placeholder;

        return $this;
    }

    /**
     * Author-supplied attributes on the entry's wrapper. Raw. The twin of
     * `Field::extraFieldWrapperAttributes()`: `entries/OrielEntryFrame.vue` is the element every
     * entry type draws through, so one bag reaches all of them.
     *
     * @param  array<string, mixed>|Closure  $attributes
     */
    public function extraEntryWrapperAttributes(array|Closure $attributes, bool $merge = false): static
    {
        return $this->pushExtraAttributes('entryWrapper', $attributes, $merge);
    }

    /**
     * Hides the label visually, keeping it on the wire as the accessible name, v5's name and
     * semantics: its wrapper emits the label with `fi-sr-only` rather than omitting it. It exists
     * for the repeatable, which renders its item schema per item, labels and all, so without it a
     * two-field repeatable prints both labels on every row.
     */
    public function hiddenLabel(bool|Closure $condition = true): static
    {
        $this->hiddenLabel = $condition;

        return $this;
    }

    #[\Override]
    protected function drawsInlineLabel(): bool
    {
        return true;
    }

    /** An entry names its attribute `name`, as in v5. */
    #[\Override]
    protected function stateKey(): string
    {
        return $this->name;
    }

    #[\Override]
    protected function selfInjectionName(): string
    {
        return 'entry';
    }

    /** @return array<string, mixed> */
    #[\Override]
    protected function closureState(): array
    {
        if (! $this->hasReadableRecord() && ! $this->declaresState()) {
            return [];
        }

        $state = $this->resolveState();

        return ['state' => $state, 'rawState' => $state];
    }

    /**
     * The raw value off the record, before formatting or decoration. state() and default() stand
     * without one, as in v5. Otherwise a missing record is a loud failure naming the entry: resolving null would render a page of blanks that reads as a data
     * problem when it is a wiring problem.
     */
    protected function resolveState(): mixed
    {
        if (! $this->hasReadableRecord() && $this->declaresState()) {
            return $this->cellState(null, static fn (): mixed => null);
        }

        if (! $this->hasReadableRecord()) {
            throw new RuntimeException(sprintf(
                'The entry "%s" has no record to resolve against. An entry reads its value from the record its Infolist provides, or from the record of the Form it sits in, so it must sit inside an Infolist::make()->record($record) container or a Form that has a record.%s',
                $this->name,
                $this->reactiveContext()?->relationScoped === true ? ' An entry inside a relation container does not read the related record.' : '',
            ));
        }

        $record = $this->readableRecord();

        return $this->cellState($record, fn (): mixed => $this->resolveDisplayState($record, $this->name));
    }

    #[\Override]
    protected function stateOwnerName(): string
    {
        return $this->name;
    }

    /**
     * The record an Infolist (or a repeatable item) lent this entry, so its visible() and hidden()
     * closures see the record it draws.
     *
     * @return array<string, mixed>
     */
    #[\Override]
    protected function evaluationBag(): array
    {
        $bag = parent::evaluationBag();

        return $this->hasRecord ? ['record' => $this->record] + $bag : $bag;
    }

    private function hasReadableRecord(): bool
    {
        return $this->hasRecord || $this->formRecord() !== null;
    }

    private function readableRecord(): mixed
    {
        return $this->hasRecord ? $this->record : $this->formRecord();
    }

    /**
     * The record of the Form this entry sits in. A relation container's subtree is bound to the
     * related record instead, which an entry does not read.
     */
    /** @return Model|array<string, mixed>|null */
    private function formRecord(): Model|array|null
    {
        $context = $this->reactiveContext();

        return $context === null || $context->relationScoped ? null : $context->record;
    }

    /**
     * An entry's props are the display definition plus the resolved value, the key set a Column
     * emits minus the table-only keys. So the renderer hands them straight to the cell component a
     * table row uses: `value` carries a scalar by default and the structured payload when the
     * entry resolves a decoration, as a row cell does.
     *
     * @return array<string, mixed>
     */
    #[\Override]
    protected function resolveProps(): array
    {
        $props = parent::resolveProps();

        $props['label'] = $this->getLabel();

        $wrapper = $this->resolvedExtraAttributes('entryWrapper');

        if ($wrapper !== []) {
            $props['extraEntryWrapperAttributes'] = (object) $wrapper;
        }

        // Omitted until set: the label is always present, and this flag only says how to draw it.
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

        if ($this->sendsValue()) {
            $props['value'] = $this->serializeCell($this->resolveState(), $this->readableRecord());
        }

        return $props;
    }

    /** False for an entry whose state lives in its children, so its state is resolved once, there. */
    protected function sendsValue(): bool
    {
        return true;
    }

    /**
     * Static display configuration a subclass contributes (badge, colour, limit and so on).
     * Separate from decoration, which is per record and rides the resolved value.
     *
     * @return array<string, mixed>
     */
    protected function entryDisplayProps(): array
    {
        return [];
    }
}
