<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Enums\Alignment;

/**
 * One column heading of a table-rendered repeatable, shared by
 * `Schema\Components\Repeater\TableColumn` and `Schema\Entries\RepeatableEntry\TableColumn`. Two
 * classes because v5 ships one per surface and they already diverge (the forms one carries
 * verticalAlignment()); one trait so the shared vocabulary is written once.
 *
 * What differs stays with each class: the subject noun in the missing-label message, and the extra
 * keys the forms twin emits between `alignment` and `width`, handed in so wire key order is
 * unchanged on both surfaces.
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

    /** A CSS width for the column, passed through verbatim into an inline `style`, as v5 does. */
    public function width(string|Closure|null $width): self
    {
        $this->width = $width;

        return $this;
    }

    /**
     * Lets the heading wrap. v5's headings are `whitespace-nowrap` by default and this is the
     * opt-out, so the flag rides the wire only when set.
     */
    public function wrapHeader(bool|Closure $condition = true): self
    {
        $this->wrapsHeader = $condition;

        return $this;
    }

    /**
     * Draws the heading visually hidden rather than dropping it. The label stays in the DOM as the
     * column's accessible name, as `hiddenLabel()` does on the entry family: dropped text would
     * leave a `<th>` naming nothing and every cell beneath it unlabelled.
     */
    public function hiddenHeaderLabel(bool|Closure $condition = true): self
    {
        $this->isHeaderLabelHidden = $condition;

        return $this;
    }

    /**
     * Resolves every closure with an empty named bag: a heading names a column, never a record.
     * Only the label is unconditional, so the common column is one key on the wire.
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
