<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Columns;

use Closure;
use Oriel\Oriel\Schema\Concerns\Display\HasTextDisplay;

/**
 * A text column in a Table. Every formatter and decoration lives in HasTextDisplay, which
 * TextEntry shares. What is left here is what a text column has and an entry does not: the wire
 * assembly point, and the parent chain the per-record decoration merges onto.
 *
 * Value formatting is a single slot, last call wins. Decoration never folds into it: a static
 * decoration rides the column definition and the cell stays a scalar; a closure decoration is per
 * record and the cell becomes a structured object.
 */
final class TextColumn extends Column
{
    use HasTextDisplay;

    private string|Closure|null $placeholder = null;

    /** The make argument is the data key, as in v5. */
    public static function make(string $key): self
    {
        $column = new self($key);
        $column->configure();

        return $column;
    }

    /**
     * v5's placeholder: drawn muted in a cell whose state is blank. The cell keeps its blank state,
     * so a sort or an export never reads the placeholder, and 0 or false are not blank.
     */
    public function placeholder(string|Closure|null $placeholder): static
    {
        $this->placeholder = $placeholder;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    #[\Override]
    public function toArray(): array
    {
        $placeholder = $this->stringOrNull($this->evaluate($this->placeholder));

        return parent::toArray() + $this->textDisplayProps() + ($placeholder === null ? [] : ['placeholder' => $placeholder]);
    }
}
