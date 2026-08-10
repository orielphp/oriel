<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns\Display;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Enums\IconPosition;

/**
 * An icon BESIDE a displayed value (ADR-0049), shared by TextColumn and
 * TextEntry. This is not IconColumn, whose icon IS the value and whose shared
 * concern is HasIconDisplay; here the text stays the content and the icon
 * annotates it.
 *
 * The icon is decorative by construction. The value beside it is the accessible
 * content, so the icon carries aria-hidden and contributes no accessible name,
 * which is the opposite of HasIconDisplay's rule (there the icon is the only
 * content, so it MUST be named). Both follow from asking what a screen reader
 * would otherwise miss.
 *
 * iconColor() is independent of color(), matching v5: the two resolve separately
 * and neither falls back to the other, so a danger-coloured icon can sit beside
 * ordinary text.
 */
trait HasTextIcon
{
    use ResolvesDisplayClosures;

    protected string|Closure|null $icon = null;

    protected IconPosition $iconPosition = IconPosition::Before;

    protected string|Closure|null $iconColor = null;

    /**
     * An icon beside the value, named from the curated registry (ADR-0024). A
     * static string is component wide; a closure is per record.
     */
    public function icon(string|Closure|null $icon): static
    {
        $this->icon = $icon;

        return $this;
    }

    /** Which side the icon sits on. `before` is the default and omitted from the wire. */
    public function iconPosition(IconPosition|string $position): static
    {
        if (is_string($position)) {
            $position = IconPosition::tryFrom($position) ?? throw new InvalidArgumentException(sprintf(
                'The icon position must be one of %s, got "%s".',
                implode(', ', array_map(static fn (IconPosition $case): string => $case->value, IconPosition::cases())),
                $position,
            ));
        }

        $this->iconPosition = $position;

        return $this;
    }

    /**
     * Colours the icon from the shared ADR-0008 vocabulary, independently of the
     * text's own color().
     */
    public function iconColor(string|Closure|null $color): static
    {
        $this->iconColor = $color;

        return $this;
    }

    /**
     * The static icon keys in canonical form.
     *
     * @return array<string, mixed>
     */
    protected function textIconProps(): array
    {
        $props = [];

        if (! ($this->icon instanceof Closure) && $this->icon !== null) {
            $props['icon'] = $this->icon;
        }

        // An icon position with no icon anywhere would be inert config; it is
        // still emitted when a CLOSURE icon may produce one per record.
        if ($this->iconPosition !== IconPosition::Before && $this->icon !== null) {
            $props['iconPosition'] = $this->iconPosition->value;
        }

        if (! ($this->iconColor instanceof Closure) && $this->iconColor !== null) {
            $props['iconColor'] = $this->iconColor;
        }

        return $props;
    }

    /**
     * The per-record icon, evaluated from the RAW state. A closure resolving to
     * null for this record simply omits the key, so one row carries an icon
     * while its siblings do not.
     *
     * @return array<string, mixed>
     */
    protected function textIconCellDecoration(mixed $value, mixed $record): array
    {
        $decoration = [];

        if ($this->icon instanceof Closure) {
            $icon = $this->stringOrNull($this->evaluateForRecord($this->icon, $value, $record));

            if ($icon !== null) {
                $decoration['icon'] = $icon;
            }
        }

        if ($this->iconColor instanceof Closure) {
            $color = $this->stringOrNull($this->evaluateForRecord($this->iconColor, $value, $record));

            if ($color !== null) {
                $decoration['iconColor'] = $color;
            }
        }

        return $decoration;
    }
}
