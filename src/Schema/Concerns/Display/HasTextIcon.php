<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns\Display;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Enums\IconPosition;
use Oriel\Oriel\Support\Contracts\HasIcon;

/**
 * An icon beside a displayed value, shared by TextColumn and TextEntry. Unlike IconColumn, whose
 * icon is the value, here the text is the content and the icon annotates it.
 *
 * The icon is decorative: the value beside it is the accessible content, so the icon is
 * aria-hidden and contributes no name, the opposite of HasIconDisplay's rule, where the icon is
 * the only content and must be named.
 *
 * iconColor() is independent of color(), as in v5, so a danger-coloured icon can sit beside
 * ordinary text.
 */
trait HasTextIcon
{
    use ResolvesDisplayClosures;

    protected string|Closure|null $icon = null;

    protected IconPosition $iconPosition = IconPosition::Before;

    protected string|Closure|null $iconColor = null;

    /**
     * An icon beside the value, named from the curated registry. A static string is
     * component-wide; a closure is per record.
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

    public function iconColor(string|Closure|null $color): static
    {
        $this->iconColor = $color;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    protected function textIconProps(): array
    {
        $props = [];

        if (! ($this->icon instanceof Closure) && $this->icon !== null) {
            $props['icon'] = $this->icon;
        }

        // A position with no icon anywhere would be inert; it is still emitted when a closure icon
        // may produce one per record.
        if ($this->iconPosition !== IconPosition::Before && $this->icon !== null) {
            $props['iconPosition'] = $this->iconPosition->value;
        }

        if (! ($this->iconColor instanceof Closure) && $this->iconColor !== null) {
            $props['iconColor'] = $this->iconColor;
        }

        return $props;
    }

    /**
     * The per-record icon, evaluated from the raw state. A closure resolving to null omits the
     * key, so one row carries an icon while its siblings do not.
     *
     * @return array<string, mixed>
     */
    protected function textIconCellDecoration(mixed $value, mixed $record): array
    {
        $decoration = [];

        // An unset icon, or a closure answering null, falls back to the case's, as in v5.
        if ($this->icon === null || $this->icon instanceof Closure) {
            $icon = $this->icon instanceof Closure ? $this->stringOrNull($this->evaluateForRecord($this->icon, $value, $record)) : null;
            $icon ??= $value instanceof HasIcon ? $value->getIcon() : null;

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
