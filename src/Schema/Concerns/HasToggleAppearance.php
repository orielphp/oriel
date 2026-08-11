<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Closure;

/**
 * The switch's on and off appearance (ADR-0060): an icon inside the thumb and a
 * colour on the track, per state.
 *
 * SHARED BY TWO SURFACES, WHICH IS THE POINT. Filament splits this across
 * `HasToggleIcons` and `HasToggleColors`, and BOTH are used by `Toggle` (the
 * form field) and `ToggleColumn` (the table cell): `ToggleColumn.php:45-47`
 * reads `getOffIcon()`/`getOnIcon()` exactly as `Toggle.php:44-46` does. Oriel
 * ships both surfaces too, so filing this under the form field alone would have
 * been the per-surface fork ADR-0049 exists to prevent — the parity row calls it
 * a field tuner and the parity row is reading only half of it.
 *
 * The two v5 traits are ONE concern here rather than two, because they have
 * exactly the same consumers and are always configured together; ADR-0016's
 * grouping rule follows the capability, not the upstream file count.
 *
 * It emits through `toggleAppearanceProps()` rather than the `prop()` helper
 * because its two consumers assemble differently: a Component resolves a props
 * bag, while a Column hand-builds its array in `toArray()`. That is the same
 * shape `displayPresentationProps()` and `displayInteractionProps()` use, and
 * it is what lets one concern serve both without either surface knowing about
 * the other.
 *
 * DEFAULTS ARE v5's, VERIFIED: `Toggle.php:43,45` resolves `getOffColor() ??
 * 'gray'` and `getOnColor() ?? 'primary'`, so both are omitted from the wire at
 * those values per ADR-0002 canonical form.
 *
 * NOT REPRODUCED: v5's `hasOnIcon()` and `hasOffIcon()`
 * (`packages/forms/src/Components/Concerns/HasToggleIcons.php:39-47`) are INERT.
 * A repository-wide search finds no consumer for either — their own declarations
 * are the only hits — while `getOnIcon()` has four call sites across the field
 * and the column. Oriel declares no such pair.
 *
 * The icons are DECORATIVE and carry `aria-hidden`, following the `HasTextIcon`
 * rule rather than the `HasIconDisplay` one: the switch already exposes its
 * state through `role="switch"` and `aria-checked`, so an icon that also
 * announced it would make a screen reader say the state twice.
 */
trait HasToggleAppearance
{
    protected string|Closure|null $onIcon = null;

    protected string|Closure|null $offIcon = null;

    protected string|Closure|null $onColor = null;

    protected string|Closure|null $offColor = null;

    /**
     * The icon shown inside the thumb while the switch is on, named from the
     * curated registry (ADR-0024 D3). Omitted from the wire when unset.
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
     * The track colour while the switch is on, from the shared ADR-0008 /
     * ADR-0010 vocabulary. `primary` is v5's resolved default and is omitted.
     *
     * Oriel's vocabulary is BOUNDED where v5's is not, and that is a divergence
     * in Oriel's favour rather than a limitation. v5 hands any string to
     * `ColorManager::getComponentClasses()`, which emits a bare
     * `fi-color-<name>` and NO custom properties at all when the name is not
     * registered (`packages/support/src/Colors/ColorManager.php:131-136`), so an
     * unregistered colour is a silent visual no-op. Here an unknown name warns
     * in development and falls back, per the ADR-0002 tolerant runtime.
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
     * The canonical appearance props, merged by whichever surface carries them.
     * Every closure resolves HERE, at serialization, and none of them asks for
     * form state, so a tuned toggle never marks its form reactive (ADR-0060 D3).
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
