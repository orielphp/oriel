<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Entries\RepeatableEntry;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Concerns\EvaluatesClosures;
use Oriel\Oriel\Schema\Enums\Alignment;

/**
 * One column heading of a `RepeatableEntry::table()` rendering (ADR-0036
 * amendment 2026-07-29), mirroring Filament v5's
 * `Infolists\Components\RepeatableEntry\TableColumn`.
 *
 * IT IS NOT A TABLE COLUMN. It shares the name with v5 and nothing else with
 * Oriel's own `Column`: it carries no key, resolves no state, and reads no
 * record. A repeatable's cells are its item schema expanded server side
 * (ADR-0036 E5), so the ENTRIES produce the values and this produces only the
 * heading above them, plus the geometry that heading imposes on its column.
 * The label is therefore mandatory and has no fallback, exactly as in v5, where
 * the constructor takes it positionally.
 */
final class TableColumn
{
    use EvaluatesClosures;

    private string|Closure $label;

    private Alignment|Closure|null $alignment = null;

    private string|Closure|null $width = null;

    private bool|Closure $wrapsHeader = false;

    private bool|Closure $isHeaderLabelHidden = false;

    private function __construct(string|Closure $label)
    {
        $this->label = $label;
    }

    public static function make(string|Closure $label): self
    {
        return new self($label);
    }

    public function alignment(Alignment|string|Closure $alignment): self
    {
        $this->alignment = is_string($alignment)
            ? Alignment::tryFrom($alignment) ?? throw new InvalidArgumentException(sprintf('Unknown alignment "%s".', $alignment))
            : $alignment;

        return $this;
    }

    /**
     * A CSS width for the column, passed through verbatim exactly as v5 passes
     * it into an inline `style`.
     */
    public function width(string|Closure|null $width): self
    {
        $this->width = $width;

        return $this;
    }

    /**
     * Let the heading wrap. v5's headings are `whitespace-nowrap` by default
     * and this is the opt-out, so the flag rides the wire only when set.
     */
    public function wrapHeader(bool|Closure $condition = true): self
    {
        $this->wrapsHeader = $condition;

        return $this;
    }

    /**
     * Draw the heading visually hidden rather than dropping it. The label stays
     * in the DOM as the column's accessible name, which is the same semantics
     * `hiddenLabel()` carries on the entry family (ADR-0036): dropping the text
     * would leave a `<th>` naming nothing, and every cell beneath it
     * unlabelled.
     */
    public function hiddenHeaderLabel(bool|Closure $condition = true): self
    {
        $this->isHeaderLabelHidden = $condition;

        return $this;
    }

    /**
     * Resolves every closure (ADR-0017 D2) with an empty named bag: a heading
     * names a column, never a record. Only the label is unconditional; the rest
     * is minimised away, so the common column is one key on the wire.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $label = $this->evaluate($this->label);

        if (! is_string($label) || $label === '') {
            throw new InvalidArgumentException('A RepeatableEntry table column requires a label: it is the only name the cells beneath it have.');
        }

        $column = ['label' => $label];

        $alignment = $this->evaluate($this->alignment);

        if ($alignment instanceof Alignment) {
            $column['alignment'] = $alignment->value;
        }

        $width = $this->evaluate($this->width);

        if (is_string($width) && $width !== '') {
            $column['width'] = $width;
        }

        if ((bool) $this->evaluate($this->wrapsHeader)) {
            $column['wrapHeader'] = true;
        }

        if ((bool) $this->evaluate($this->isHeaderLabelHidden)) {
            $column['hiddenHeaderLabel'] = true;
        }

        return $column;
    }
}
