<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use InvalidArgumentException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Concerns\HasColumns;
use Oriel\Oriel\Schema\Enums\TextSize;
use Oriel\Oriel\Schema\Support\GridVocabulary;

/**
 * v5's UnorderedList: children plus a size and v5's two-column default from `sm` up. The list
 * semantics are the point: a screen reader hears the item count and position.
 */
final class UnorderedList extends Component
{
    use HasColumns;

    private const array DEFAULT_COLUMNS = ['sm' => 2];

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
     * v5 sets `columns(['sm' => 2])` in its setUp(), and an omitted prop means that, so it is the
     * only value omitted: `columns(1)` has to reach the wire.
     *
     * @param  int|array<string, int|null>  $columns
     */
    public function columns(int|array $columns = 2): static
    {
        $normalized = GridVocabulary::normalizeColumns($columns);

        // The grid reads a bare number as lg, this list as every width, so an lg count stays keyed.
        if (is_array($columns) && is_int($normalized) && isset($columns['lg'])) {
            $normalized = ['lg' => $normalized];
        }

        return $this->propUnless('columns', $normalized, self::DEFAULT_COLUMNS);
    }

    /** Required by the trait; columns() above does not read it. */
    protected function columnsWireDefault(): int
    {
        return 1;
    }

    protected function type(): string
    {
        return 'unordered-list';
    }
}
