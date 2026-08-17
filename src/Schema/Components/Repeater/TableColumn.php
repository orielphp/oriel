<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Repeater;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Concerns\EvaluatesClosures;
use Oriel\Oriel\Schema\Enums\Alignment;
use Oriel\Oriel\Schema\Support\FlexVocabulary;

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
 * `verticalAlignment()` lands here in 2026-08-17's amendment to ADR-0064, and
 * it lands ONLY here: the divergence between the two TableColumn surfaces is
 * wider than that record's `markAsRequired()` note said, because v5's infolists
 * `RepeatableEntry\TableColumn` does not use `HasVerticalAlignment` at all
 * (v5.7.6, read whole). So this is a second forms-only member rather than a
 * shared-vocabulary key, and the entries column is deliberately left alone.
 *
 * Unlike `alignment()`, this one needs no divergence. v5 reads it in exactly
 * one place, on the cell (`Repeater.php:2070`, the only `getVerticalAlignment()`
 * reader in the file, where `getAlignment()`/`getWidth()` are read at `:1966-67`
 * building the header), and a header row one line tall has no cross-axis space
 * to distribute anyway, so cell-only is both v5's behaviour and the only
 * behaviour that means anything.
 *
 * One v5 member is deliberately NOT here. `markAsRequired()` is a cosmetic
 * asterisk UNSYNCED with the paired field's actual `required()` (v5.7.6
 * `Repeater.php:1980` draws it from the column while validation reads the
 * field), a second source of truth an author must keep aligned by hand; Oriel
 * derives the header's asterisk from the paired field's own `required` prop
 * instead.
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

    private string|Closure|null $verticalAlignment = null;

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
     * Cross-axis alignment of the column's CELLS (ADR-0064 amendment
     * 2026-08-17), Filament's `verticalAlignment()` on the forms TableColumn.
     *
     * Bounded through FlexVocabulary at its THIRD consumer, after the ADR-0032
     * Flex node and the ADR-0034 layout Stack, and bounded for that class's
     * standing reason: the renderer resolves the value through a literal class
     * table, so a value with no row has no class to become. v5's own string
     * branch is the opposite — `getVerticalAlignment()` returns any
     * unrecognised string unchanged and `Repeater.php:2073` interpolates it
     * straight into the cell's `class`, so `verticalAlignment('sr-only')` is an
     * arbitrary class injection there. Refused here on the same reasoning
     * ADR-0034 L1 refused a fourth `space()` tier.
     *
     * "start" is the wire default and is omitted: the renderer's table cells
     * already paint `align-top`, so start is what a column with no call to this
     * method has always rendered as. That differs from v5, whose own default is
     * no class at all, resolving to a `<td>`'s UA `vertical-align: middle` — but
     * v5's default is also what its table-column docs call `verticallyAlignCenter()`
     * "the default", and matching its DEFAULT here would silently restyle every
     * table repeater already shipped. The vocabulary matches v5 exactly
     * (start/center/end); only the omitted value differs, and it is recorded.
     */
    public function verticalAlignment(string|Closure $alignment): self
    {
        $this->verticalAlignment = $alignment instanceof Closure
            ? $alignment
            : FlexVocabulary::normalizeVerticalAlignment($alignment);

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

        $verticalAlignment = $this->evaluate($this->verticalAlignment);

        if (is_string($verticalAlignment) && $verticalAlignment !== '') {
            // A Closure escapes the setter's guard, so it is bounded on the way
            // out instead (the ADR-0017 deferred-guard shape Flex::boundedProp
            // uses), and "start" folds onto the omitted default either way.
            $verticalAlignment = FlexVocabulary::normalizeVerticalAlignment($verticalAlignment);

            if ($verticalAlignment !== 'start') {
                $column['verticalAlignment'] = $verticalAlignment;
            }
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
