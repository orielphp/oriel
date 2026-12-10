<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Closure;

/**
 * An icon on a container's header.
 *
 * Not `Display\HasTextIcon`: that one annotates a displayed value and is record-shaped (per-record
 * closures, an `iconPosition()`, a table cell decoration). A container has no record and no value,
 * so all of that would be inert here, and it needs an `iconSize()` that `HasTextIcon` lacks.
 *
 * The icon is decorative: a container's accessible name comes from its heading, so the renderer
 * gives the icon `aria-hidden`, as v5 does for every icon it emits.
 *
 * `iconColor()` is independent of any `color()` the component carries, as in v5. No size default
 * lives here: v5 sizes a section's, a callout's and an empty state's icons differently, so the
 * default is the consuming component's and the wire carries a size only when set.
 */
trait HasContainerIcon
{
    public function icon(string|Closure|null $icon): static
    {
        if ($icon === null) {
            return $this;
        }

        return $this->prop('icon', $icon);
    }

    public function iconColor(string|Closure|null $color): static
    {
        if ($color === null) {
            return $this;
        }

        return $this->prop('iconColor', $color);
    }

    /** Any string passes unchecked; the renderer draws `xs`, `sm`, `md`, `lg`, `xl` or `2xl`. */
    public function iconSize(string|Closure|null $size): static
    {
        if ($size === null) {
            return $this;
        }

        return $this->prop('iconSize', $size);
    }
}
