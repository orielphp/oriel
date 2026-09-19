<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use InvalidArgumentException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Concerns\HasColumns;
use Oriel\Oriel\Schema\Enums\TextSize;

/**
 * A bulleted list of components (ADR-0086): v5's `UnorderedList` prime.
 *
 * It is a children-only container, the shape `Stack` already has, plus a size
 * and v5's own two-column default from the `sm` breakpoint up.
 *
 * The LIST SEMANTICS are the whole point rather than the bullets: a reader
 * using a screen reader is told how many items there are and which one they
 * are on, which no stack of text nodes conveys.
 */
final class UnorderedList extends Component
{
    use HasColumns;

    /**
     * @param  array<Component>  $components
     */
    public static function make(array $components = []): static
    {
        $list = self::instantiate();

        if ($components !== []) {
            $list->schema($components);
        }

        $list->configure();

        return $list;
    }

    /** The type size of the list's items, v5's `size()`. */
    public function size(TextSize|string $size): static
    {
        $value = $size instanceof TextSize
            ? $size
            : (TextSize::tryFrom($size) ?? throw new InvalidArgumentException(sprintf(
                'The text size must be one of %s, got "%s".',
                implode(', ', array_map(static fn (TextSize $case): string => $case->value, TextSize::cases())),
                $size,
            )));

        return $this->propUnless('size', $value->value, TextSize::Medium->value);
    }

    /**
     * v5 sets `columns(['sm' => 2])` in its own `setUp()`, so a list of more
     * than a couple of items flows into two columns from the small breakpoint
     * up rather than running down the page.
     */
    protected function columnsWireDefault(): int
    {
        return 1;
    }

    protected function type(): string
    {
        return 'unordered-list';
    }
}
