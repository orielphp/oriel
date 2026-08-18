<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Enums\Alignment;

/**
 * One column heading of a table-rendered repeatable, shared by the forms and
 * infolists twins (`Schema\Components\Repeater\TableColumn`, ADR-0064, and
 * `Schema\Entries\RepeatableEntry\TableColumn`, ADR-0036 amendment).
 *
 * WHY A TRAIT AND STILL TWO CLASSES. ADR-0064 records the decision that these
 * stay two classes, because v5 ships one per surface and the surfaces already
 * diverge (the forms one carries verticalAlignment(), the infolists one does
 * not), so a single shared class would couple two authoring surfaces v5 keeps
 * apart. That decision is about the CLASS. What it said about the vocabulary was
 * that it "is shared instead" — and it was shared only in prose: 95 body lines
 * were byte identical across the two files, so every fix landed twice or once.
 * This makes the sharing real without merging the surfaces.
 *
 * The two things that genuinely differ stay with their class: the subject noun
 * in the missing-label message, passed in, and the extra keys the forms twin
 * emits between `alignment` and `width`, handed in so wire key ORDER is
 * unchanged on both surfaces (the fixtures are byte frozen).
 */
trait HasTableColumnHeading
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
     * @param  array<string, mixed>  $afterAlignment
     * @return array<string, mixed>
     */
    private function headingArray(string $subject, array $afterAlignment = []): array
    {
        $label = $this->evaluate($this->label);

        if (! is_string($label) || $label === '') {
            throw new InvalidArgumentException(sprintf('A %s requires a label: it is the only name the cells beneath it have.', $subject));
        }

        $column = ['label' => $label];

        $alignment = $this->evaluate($this->alignment);

        if ($alignment instanceof Alignment) {
            $column['alignment'] = $alignment->value;
        }

        $column += $afterAlignment;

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
