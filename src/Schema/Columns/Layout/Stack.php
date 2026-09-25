<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Columns\Layout;

use Oriel\Oriel\Schema\Columns\Column;
use Oriel\Oriel\Schema\Enums\Alignment;
use Oriel\Oriel\Schema\Support\FlexVocabulary;

/**
 * A column of children stacked vertically, v5's
 * `Columns\Layout\Stack::make($schema)->alignment()->space()`.
 *
 * A Stack is a `flex-col` box, so its alignment is the cross axis and resolves to the `items-*`
 * family FlexVocabulary bounds. The method is v5's `alignment()` with the alignStart, alignCenter
 * and alignEnd sugar Column carries, and the wire key is `align`, as on a Column.
 *
 * space() is bounded to v5's three tiers. v5 maps 1, 2, 3 onto fi-gap-sm, md, lg and passes
 * anything else through as a raw class name; Oriel refuses a fourth value, because the renderer
 * resolves the tier through a literal class table and a value with no row would emit nothing.
 */
final class Stack extends Component
{
    private ?string $align = null;

    private ?int $space = null;

    /**
     * @param  array<Column|Component>  $schema
     */
    public static function make(array $schema): self
    {
        $stack = new self;
        $stack->schema($schema);
        $stack->configure();

        return $stack;
    }

    /** Cross-axis alignment of the stacked children. "start" is the default and is omitted. */
    public function alignment(Alignment|string $alignment): self
    {
        $value = $alignment instanceof Alignment ? $alignment->value : $alignment;
        $normalized = FlexVocabulary::normalizeVerticalAlignment($value);

        $this->align = $normalized === 'start' ? null : $normalized;

        return $this;
    }

    public function alignStart(): self
    {
        return $this->alignment(Alignment::Start);
    }

    public function alignCenter(): self
    {
        return $this->alignment(Alignment::Center);
    }

    public function alignEnd(): self
    {
        return $this->alignment(Alignment::End);
    }

    /**
     * The vertical rhythm between stacked children, in v5's three tiers: 1 small, 2 medium, 3
     * large. Unset means no gap, as in v5.
     */
    public function space(int $space): self
    {
        $this->space = FlexVocabulary::normalizeSpace($space);

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    protected function containerProps(): array
    {
        $props = [];

        if ($this->align !== null) {
            $props['align'] = $this->align;
        }

        if ($this->space !== null) {
            $props['space'] = $this->space;
        }

        return $props;
    }

    protected function type(): string
    {
        return 'stack';
    }
}
