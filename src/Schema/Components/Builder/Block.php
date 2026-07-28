<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Builder;

use Closure;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Concerns\HasColumns;
use Oriel\Oriel\Schema\Concerns\HasLabel;

/**
 * One type of block a Builder can hold, and the boundary each stored block of
 * that type is drawn inside (ADR-0043 B1).
 *
 * It is deliberately ONE class doing both jobs, which is what let the Builder
 * ship without a `blocks` prop at all. A Block is the authoring surface
 * (`Block::make('heading')->schema([...])->icon('heading')`), and a clone of it
 * is also the `builder-item` node the wire carries: the expanded items are
 * clones with real indices in their field names, and the `template` slot holds
 * one clone per declared type with the wildcard still in place. So the picker's
 * whole menu -- every type, its label and its icon -- is already on the wire as
 * the templates the client has to have anyway, and nothing had to be sent twice.
 *
 * This mirrors v5, where `Builder\Block` extends the schema Component rather
 * than Field and its `getLabel()` serves both the picker entry and the item
 * heading.
 *
 * The name is the DISCRIMINATOR. It is what the stored `type` key holds, what a
 * FormRequest matches on, and what the client resolves back to a template, so it
 * is required and must be unique within one Builder (the Builder guards that).
 */
final class Block extends Component
{
    use HasColumns;
    use HasLabel;

    /**
     * The block's name is its essential argument and comes first, Filament-style
     * (`Block::make('heading')`). A nameless block has no discriminator to store
     * and nothing for the client to resolve, so it is author misuse and fails
     * fast, exactly as a nameless Field does.
     */
    public static function make(?string $name = null): static
    {
        if ($name === null || $name === '') {
            throw new InvalidArgumentException('A Builder block requires a non-empty name: the name is the type discriminator stored beside the block, so a block without one cannot be saved or read back.');
        }

        if (str_contains($name, '.')) {
            throw new InvalidArgumentException('A Builder block name cannot carry a path segment; ['.$name.'] contains a dot, and the block name is a single stored value rather than a path.');
        }

        $block = self::instantiate();
        $block->prop('blockType', $name);
        $block->configure();

        return $block;
    }

    /**
     * An icon for this type, resolved through the ADR-0024 registry because it
     * is an author-supplied string reaching the renderer, unlike the Builder's
     * own chrome glyphs, which are imported directly.
     */
    public function icon(string|Closure $icon): static
    {
        return $this->prop('icon', $icon);
    }

    /**
     * The most blocks of THIS type the reader may add, v5's per-block
     * `maxItems()`. A client affordance that greys the type out in the picker
     * once it is reached; the FormRequest enforces (ADR-0005).
     */
    public function maxItems(int|Closure $count): static
    {
        return $this->prop('maxItems', $count);
    }

    /** The stored discriminator this block answers to. */
    public function blockType(): string
    {
        $type = $this->propValue('blockType');

        return is_string($type) ? $type : '';
    }

    /**
     * A stored block whose type this schema no longer declares (BD5).
     *
     * Not part of the authoring surface: the Builder constructs one when it
     * meets a `type` it has no Block for. It carries no schema, so there is
     * nothing to edit, and it carries the stored data verbatim so submitting the
     * form gives it back unchanged. v5 filters such an item out of rendering
     * entirely while still saving it, which loses the reader's content with no
     * sign that it is there; naming it is the ADR-0002 tolerant-runtime reading
     * of the same situation.
     *
     * @param  array<string, mixed>  $data
     */
    public static function unknown(string $type, array $data): static
    {
        $block = static::instantiate();
        $block->prop('blockType', $type);
        $block->prop('unknown', true);
        $block->prop('itemData', $data);
        $block->configure();

        return $block;
    }

    /**
     * A block with no explicit label is titled from its own name, so a picker
     * entry is never blank. v5 does the same kebab-to-title-case fallback in
     * `Block::getLabel()`.
     */
    protected function resolveProps(): array
    {
        $props = parent::resolveProps();

        if (($props['unknown'] ?? false) !== true && ($props['label'] ?? null) === null) {
            $props['label'] = Str::headline($this->blockType());
        }

        return $props;
    }

    /**
     * A block lays its fields out in one column unless the author asked for a
     * grid, matching how a repeater item stacks its own.
     */
    protected function columnsWireDefault(): int
    {
        return 1;
    }

    protected function type(): string
    {
        return 'builder-item';
    }
}
