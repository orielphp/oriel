<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Closure;

/**
 * The switch's on and off appearance: an icon inside the thumb and a colour on the track, per
 * state.
 *
 * Shared by `Toggle` and `ToggleColumn`, as v5's `HasToggleIcons` and `HasToggleColors` are. The
 * two v5 traits are one concern here because they have the same consumers and are always
 * configured together. It emits through `toggleAppearanceProps()` rather than `prop()` because a
 * Component resolves a props bag while a Column hand-builds its array in `toArray()`.
 *
 * Defaults are v5's: off `gray` and on `primary`, both omitted at those values. v5's `hasOnIcon()`
 * and `hasOffIcon()` have no consumer anywhere, so Oriel declares no such pair.
 *
 * The icons are decorative and `aria-hidden`: the switch already exposes its state through
 * `role="switch"` and `aria-checked`, so an announced icon would say the state twice.
 */
trait HasToggleAppearance
{
    protected string|Closure|null $onIcon = null;

    protected string|Closure|null $offIcon = null;

    protected string|Closure|null $onColor = null;

    protected string|Closure|null $offColor = null;

    /**
     * The icon inside the thumb while the switch is on, named from the curated registry. Omitted
     * when unset.
     */
    public function onIcon(string|Closure|null $icon): static
    {
        $this->onIcon = $icon;

        return $this;
    }

    /** The icon shown inside the thumb while the switch is off. */
    public function offIcon(string|Closure|null $icon): static
    {
        $this->offIcon = $icon;

        return $this;
    }

    /**
     * The track colour while the switch is on. `primary` is v5's resolved default and is omitted.
     *
     * The vocabulary is bounded where v5's is not: v5 emits a bare `fi-color-<name>` and no custom
     * properties for an unregistered name, a silent visual no-op. Here an unknown name warns in
     * development and falls back.
     */
    public function onColor(string|Closure|null $color): static
    {
        $this->onColor = $color;

        return $this;
    }

    /** The track colour while the switch is off. `gray` is v5's resolved default. */
    public function offColor(string|Closure|null $color): static
    {
        $this->offColor = $color;

        return $this;
    }

    /**
     * The canonical appearance props, merged by whichever surface carries them. Every closure
     * resolves here at serialization with no form state, so a tuned toggle never marks its form
     * reactive.
     *
     * @return array<string, string>
     */
    protected function toggleAppearanceProps(): array
    {
        $props = [];

        foreach (['onIcon' => $this->onIcon, 'offIcon' => $this->offIcon] as $key => $icon) {
            $resolved = $this->evaluate($icon);

            if (is_string($resolved) && $resolved !== '') {
                $props[$key] = $resolved;
            }
        }

        foreach ([['onColor', $this->onColor, 'primary'], ['offColor', $this->offColor, 'gray']] as [$key, $color, $default]) {
            $resolved = $this->evaluate($color);

            if (is_string($resolved) && $resolved !== '' && $resolved !== $default) {
                $props[$key] = $resolved;
            }
        }

        return $props;
    }
}
