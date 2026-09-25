<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Columns\Layout;

use Oriel\Oriel\Schema\Columns\Column;
use Oriel\Oriel\Schema\Support\GridVocabulary;

/**
 * A row of children side by side, v5's `Columns\Layout\Split::make($schema)->from($breakpoint)`.
 * The row stacks below the named breakpoint and sits side by side from it, the semantics the Flex
 * node carries, through the same bounded breakpoint vocabulary and the same literal Tailwind class
 * table. v5 interpolates any string into a class name; Oriel bounds it, because a value with no
 * table row has no class to become and would silently render nothing.
 */
final class Split extends Component
{
    private ?string $from = null;

    /**
     * @param  array<Column|Component>  $schema
     */
    public static function make(array $schema): self
    {
        $split = new self;
        $split->schema($schema);
        $split->configure();

        return $split;
    }

    /**
     * The breakpoint the row becomes horizontal at, stacking below it. Omitted when it means
     * horizontal everywhere, both the unset default and what "default" spells.
     */
    public function from(string $breakpoint): self
    {
        $this->from = GridVocabulary::normalizeFromBreakpoint($breakpoint);

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    protected function containerProps(): array
    {
        return $this->from === null ? [] : ['from' => $this->from];
    }

    protected function type(): string
    {
        return 'split';
    }
}
