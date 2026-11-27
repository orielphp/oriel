<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Enums\IconPosition;
use Oriel\Oriel\Schema\Enums\Size;

/**
 * How an action's button or a group's trigger is drawn: icon, icon position, size and tooltip, on
 * an action and an action group. The icon is decorative beside the label; an icon button keeps
 * the label as its accessible name.
 *
 * `size()` is emitted whenever set, `md` included, because the default is the host's: a row
 * action is drawn small, as v5's row actions default to `Size::Small`.
 */
trait HasTriggerChrome
{
    /** False is v5's `icon(null)`: no icon, not even a preset's default. */
    private string|Closure|false|null $icon = null;

    private IconPosition|string|Closure|null $iconPosition = null;

    private Size|string|Closure|null $size = null;

    private string|Closure|null $tooltip = null;

    /** A registered icon name (see `registerIcons()`); null or an empty string draws none, as v5's. */
    public function icon(string|Closure|null $icon): static
    {
        $this->icon = $icon === '' || $icon === null ? false : $icon;

        return $this;
    }

    public function iconPosition(IconPosition|string|Closure|null $position): static
    {
        if (is_string($position)) {
            self::triggerIconPosition($position);
        }

        $this->iconPosition = $position;

        return $this;
    }

    public function size(Size|string|Closure|null $size): static
    {
        if (is_string($size)) {
            self::triggerSize($size);
        }

        $this->size = $size;

        return $this;
    }

    public function tooltip(string|Closure|null $tooltip): static
    {
        $this->tooltip = $tooltip;

        return $this;
    }

    /**
     * The resolved trigger chrome. The position rides only beside an icon drawn with its label,
     * since alone, or with no icon, it places nothing.
     *
     * @return array<string, string>
     */
    protected function triggerChromeProps(bool $iconOnly): array
    {
        $props = [];
        $icon = match (true) {
            $this->icon === false, $this->leftForRowChrome($this->icon) => null,
            $this->icon === null => $this->defaultIcon(),
            default => $this->evaluate($this->icon),
        };

        if ($icon !== null && $icon !== '') {
            if (! is_string($icon)) {
                throw new InvalidArgumentException(sprintf('An icon() closure returns a registered icon name, got %s.', get_debug_type($icon)));
            }

            $props['icon'] = $icon;
        }

        $position = self::triggerIconPosition($this->evaluate($this->iconPosition));

        if ($position === IconPosition::After && (isset($props['icon']) || $this->leftForRowChrome($this->icon)) && ! $iconOnly) {
            $props['iconPosition'] = $position->value;
        }

        $size = self::triggerSize($this->evaluate($this->size));

        if ($size !== null) {
            $props['size'] = $size->value;
        }

        $tooltip = $this->leftForRowChrome($this->tooltip) ? null : $this->evaluate($this->tooltip);

        if (is_string($tooltip) && $tooltip !== '') {
            $props['tooltip'] = $tooltip;
        }

        return $props;
    }

    /** The icon drawn when none was set, v5's `getIcon(default:)`. */
    protected function defaultIcon(): mixed
    {
        return null;
    }

    /** Whether a row resolves this value from its record instead of the node (ADR-0160). */
    protected function leftForRowChrome(mixed $value): bool
    {
        return false;
    }

    /** Whether any trigger chrome is set, for a container that draws no trigger to refuse it. */
    protected function declaresTriggerChrome(): bool
    {
        return ($this->icon !== null && $this->icon !== false) || $this->iconPosition !== null || $this->size !== null || $this->tooltip !== null;
    }

    private static function triggerIconPosition(mixed $position): ?IconPosition
    {
        if ($position === null || $position instanceof IconPosition) {
            return $position;
        }

        return (is_string($position) ? IconPosition::tryFrom($position) : null)
            ?? throw new InvalidArgumentException(sprintf('An icon position is "before" or "after", got %s.', var_export($position, true)));
    }

    private static function triggerSize(mixed $size): ?Size
    {
        if ($size === null || $size instanceof Size) {
            return $size;
        }

        return (is_string($size) ? Size::tryFrom($size) : null)
            ?? throw new InvalidArgumentException(sprintf('An action size is one of xs, sm, md, lg, xl, got %s.', var_export($size, true)));
    }
}
