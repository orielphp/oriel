<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Columns\Layout;

use Oriel\Oriel\Schema\Columns\Column;
use Oriel\Oriel\Schema\Support\GridVocabulary;

/**
 * A row of children side by side (ADR-0034 L1), mirroring the verified Filament
 * v5 `Columns\Layout\Split::make($schema)->from($breakpoint)`.
 *
 * The row stacks below the named breakpoint and sits side by side from it,
 * which is v5's semantics for the same method and exactly the semantics the
 * ADR-0032 Flex node already carries. That is not a coincidence and it is not a
 * second mechanism: `from()` rides the SAME bounded ADR-0028 breakpoint
 * vocabulary and resolves through the SAME literal Tailwind class table in the
 * renderer's dist. v5 accepts any unvalidated string here and interpolates it
 * straight into a class name; Oriel bounds it, because a value with no table
 * row has no class to become and would silently render nothing.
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
     * The breakpoint the row becomes horizontal at, stacking below it. Omitted
     * from the wire when it means "horizontal everywhere", which is both the
     * unset default and what the "default" breakpoint spells.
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
