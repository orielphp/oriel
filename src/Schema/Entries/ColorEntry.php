<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Entries;

use Oriel\Oriel\Schema\Concerns\Display\HasColorSwatchDisplay;

/**
 * An entry that renders a colour value as a swatch (ADR-0036 E3), the
 * infolist sibling of ColorColumn. See HasColorSwatchDisplay for the shared
 * accessible-name and copy rules both types follow.
 *
 * The cell is always structured: `{ value, label }` (ADR-0024 D2). An entry has
 * no row anchor, so unlike ColorColumn there is no isRecordLinkEligible() to
 * widen here. The copyable-versus-clickable refusal DOES apply though: it
 * guards against nesting two interactive controls in one swatch, which has
 * nothing to do with a row anchor.
 */
final class ColorEntry extends Entry
{
    use HasColorSwatchDisplay;

    protected function type(): string
    {
        return 'color-entry';
    }

    protected function guardExclusiveCellBehaviour(): void
    {
        parent::guardExclusiveCellBehaviour();
        $this->guardCopyableIsNotAlsoClickable();
    }

    /**
     * @return array<string, mixed>
     */
    protected function entryDisplayProps(): array
    {
        return $this->colorSwatchDisplayProps();
    }

    /**
     * The colour cell: `{ value, label }`, plus whatever per-record decoration
     * the base contributes. Always structured, because a bare colour string
     * could not carry its own accessible name.
     */
    public function serializeCell(mixed $value, mixed $record = null): mixed
    {
        return $this->serializeColorSwatchCell($value, $record);
    }
}
