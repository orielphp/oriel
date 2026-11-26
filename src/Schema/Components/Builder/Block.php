<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Builder;

use Closure;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Concerns\CanBeDisabled;
use Oriel\Oriel\Schema\Concerns\HasColumns;
use Oriel\Oriel\Schema\Concerns\HasLabel;

/**
 * One block type a Builder holds, and the `builder-item` node each stored block of that type
 * renders as (v5's Builder\Block also extends the schema Component). The templates carry every
 * type's label and icon, so the picker needs no `blocks` prop.
 *
 * The name is the stored `type` discriminator: required, and unique within a Builder.
 */
final class Block extends Component
{
    use CanBeDisabled;
    use HasColumns;
    use HasLabel;

    /** A nameless block has no discriminator, so it fails fast. */
    #[\Override]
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
     * Resolved through the icon registry: an author string, unlike the Builder's own imported
     * glyphs.
     */
    public function icon(string|Closure $icon): static
    {
        return $this->prop('icon', $icon);
    }

    /** Greys the type out in the picker; composition enforces it. */
    public function maxItems(int|Closure $count): static
    {
        return $this->prop('maxItems', $count);
    }

    /** @internal For the composed rule. */
    public function getMaxItems(): ?int
    {
        $count = $this->evaluate($this->propValue('maxItems'), $this->evaluationBag());

        return is_int($count) ? $count : null;
    }

    /** @internal The label a message names the block by: its own, else v5's headline of the name. */
    public function resolvedLabel(): string
    {
        $label = $this->evaluate($this->propValue('label'), $this->evaluationBag());

        return is_string($label) && $label !== '' ? $label : Str::headline($this->blockType());
    }

    public function blockType(): string
    {
        $type = $this->propValue('blockType');

        return is_string($type) ? $type : '';
    }

    /**
     * A stored block whose type this schema no longer declares: no schema, and its data carried
     * verbatim so a submit returns it unchanged.
     *
     * @param  array<string, mixed>  $data
     */
    public static function unknown(string $type, array $data): static
    {
        $block = self::instantiate();
        $block->prop('blockType', $type);
        $block->prop('unknown', true);
        $block->prop('itemData', $data);
        $block->configure();

        return $block;
    }

    /** An unlabelled block is titled from its name, kebab to title, as in v5. */
    #[\Override]
    protected function resolveProps(): array
    {
        $props = parent::resolveProps();

        if (($props['unknown'] ?? false) !== true && ($props['label'] ?? null) === null) {
            $props['label'] = Str::headline($this->blockType());
        }

        return $props;
    }

    /** One column by default, like a repeater item. */
    #[\Override]
    protected function columnsWireDefault(): int
    {
        return 1;
    }

    /**
     * What this block changes about the builder's item actions, by key: hidden, or the url its
     * closure answered for this block.
     *
     * @param  array<string, array{hidden?: true, url?: string}>  $overrides
     */
    public function itemActions(array $overrides): static
    {
        return $this->prop('itemActions', $overrides);
    }

    #[\Override]
    protected function type(): string
    {
        return 'builder-item';
    }
}
