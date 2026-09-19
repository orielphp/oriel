<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Closure;

/**
 * An icon on a CONTAINER's header (ADR-0086), the container-side half of an
 * icon family Oriel previously had only on leaves.
 *
 * WHY THIS IS NOT `Display\HasTextIcon`, which is the trait a reader reaches
 * for first. That one annotates a DISPLAYED VALUE and is record-shaped: its
 * icon and colour both accept per-record closures, it carries an
 * `iconPosition()` because the value it sits beside has two sides, and it
 * exposes `textIconCellDecoration()` so a table cell can resolve a different
 * icon per row. A container has no record and no value, so every one of those
 * would be inert here, and it has an `iconSize()` that `HasTextIcon` has not
 * got. The two families share a name and nothing else.
 *
 * The icon is DECORATIVE, and that is a structural claim rather than a style
 * one. A container's accessible name comes from its heading; an icon beside
 * that heading adds nothing a reader would otherwise miss, so the renderer
 * gives it `aria-hidden`. v5 reaches the same place from the other end: its
 * `generate_icon_html()` bakes `aria-hidden` into every icon it emits
 * (`support/helpers.php`), so no v5 container icon is ever named either.
 *
 * `iconColor()` is independent of any `color()` the component may also carry,
 * matching v5: the two resolve separately and neither falls back to the other
 * (`Section::toEmbeddedHtml()` reads `getIconColor() ?? 'gray'` with no
 * reference to the component's own colour).
 *
 * No size DEFAULT lives here. v5 defaults a section's icon to `IconSize::Large`
 * and sizes a callout's and an empty state's differently, so the default is the
 * consuming component's to hold and the wire carries a size only when the
 * author set one.
 */
trait HasContainerIcon
{
    /** An icon named from the curated registry (ADR-0024). */
    public function icon(string|Closure|null $icon): static
    {
        if ($icon === null) {
            return $this;
        }

        return $this->prop('icon', $icon);
    }

    /** Colours the icon from the shared vocabulary (ADR-0008, ADR-0010). */
    public function iconColor(string|Closure|null $color): static
    {
        if ($color === null) {
            return $this;
        }

        return $this->prop('iconColor', $color);
    }

    /** One of the shared icon sizes (`sm`, `md`, `lg`, `xl`). */
    public function iconSize(string|Closure|null $size): static
    {
        if ($size === null) {
            return $this;
        }

        return $this->prop('iconSize', $size);
    }
}
