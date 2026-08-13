<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Repeater;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Concerns\EvaluatesClosures;
use Oriel\Oriel\Schema\Enums\Alignment;

/**
 * One column heading of a `Repeater::table()` rendering (ADR-0064), mirroring
 * Filament v5's `Forms\Components\Repeater\TableColumn`.
 *
 * A FORMS TWIN, not the Entries class reused. v5 deliberately ships two
 * TableColumn classes, one per surface, and their surfaces already diverge
 * (the forms one carries `markAsRequired()`, the infolists one does not), so
 * one shared class would couple two authoring surfaces v5 keeps apart. The
 * VOCABULARY is shared instead: label mandatory with no fallback, alignment,
 * a verbatim CSS width, wrapHeader, hiddenHeaderLabel — the same five keys the
 * ADR-0049 entries column serializes, so the renderer reads one column shape.
 *
 * Two v5 members are deliberately NOT here. `markAsRequired()` is a cosmetic
 * asterisk UNSYNCED with the paired field's actual `required()` (v5.7.6
 * `Repeater.php:1980` draws it from the column while validation reads the
 * field), a second source of truth an author must keep aligned by hand; Oriel
 * derives the header's asterisk from the paired field's own `required` prop
 * instead. `verticalAlignment()` is filed, not built (ADR-0064).
 *
 * DIVERGENCE: v5 applies `alignment()` and `width()` to the HEADER cell only
 * (documented, `12-repeater.md:717-734`), so a right-aligned heading sits over
 * left-aligned cells. Oriel's renderer applies the alignment to the header and
 * its column's cells together, which is what a column alignment means.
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
     * in the DOM as the column's accessible name, the same semantics the
     * ADR-0049 entries column carries: dropping the text would leave a `<th>`
     * naming nothing, and every cell beneath it unlabelled.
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
            throw new InvalidArgumentException('A repeater table column requires a label: it is the only name the cells beneath it have.');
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
