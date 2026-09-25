<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Closure;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Concerns\HasContainerIcon;
use Oriel\Oriel\Schema\Concerns\ResolvesChrome;

/**
 * v5's Callout on Section's container chrome. status() takes any string, as in v5: the four named
 * statuses only add a default icon and colour. There is no `error` alias for "danger".
 */
final class Callout extends Component
{
    use HasContainerIcon;
    use ResolvesChrome;

    /** The Oriel icon names for the four heroicons v5 uses per status. */
    private const STATUS_ICONS = [
        'danger' => 'circle-x',
        'info' => 'info',
        'success' => 'circle-check',
        'warning' => 'circle-alert',
    ];

    public static function make(?string $heading = null): static
    {
        $callout = self::instantiate();

        if ($heading !== null) {
            $callout->heading($heading);
        }

        $callout->configure();

        return $callout;
    }

    public function heading(string|Closure $heading): static
    {
        return $this->prop('heading', $heading);
    }

    public function description(string|Closure $description): static
    {
        return $this->prop('description', $description);
    }

    /** `gray` is the default and is omitted; an explicit colour beats the status's, as in v5. */
    public function color(string|Closure $color): static
    {
        return $this->propUnlessResolved('color', $color, 'gray');
    }

    /** Any string; the four v5 names also carry a default icon and a screen-reader announcement. */
    public function status(string|Closure $status): static
    {
        return $this->prop('status', $status);
    }

    public function danger(): static
    {
        return $this->status('danger');
    }

    public function info(): static
    {
        return $this->status('info');
    }

    public function success(): static
    {
        return $this->status('success');
    }

    public function warning(): static
    {
        return $this->status('warning');
    }

    /**
     * Content under the callout's text, typically actions.
     *
     * @param  array<Component>  $components
     */
    public function footer(array $components): static
    {
        return $this->slot('footer', $components);
    }

    /**
     * v5's other name for footer(). A flex item grows by default, so an aligned action needs
     * `grow(false)`.
     *
     * @param  array<Component>  $components
     */
    public function actions(array $components): static
    {
        return $this->footer($components);
    }

    /**
     * Content pinned to the callout's top corner, typically a dismiss control.
     *
     * @param  array<Component>  $components
     */
    public function controls(array $components): static
    {
        return $this->slot('controls', $components);
    }

    /**
     * Actions pinned to the callout's top corner. v5's other name for
     * controls().
     *
     * @param  array<Component>  $components
     */
    public function controlActions(array $components): static
    {
        return $this->controls($components);
    }

    /**
     * A status resolves server side into its implied colour and icon (when unset) and a
     * screen-reader announcement, since colour and icon carry it for sighted readers. An unknown
     * status resolves none of them, as in v5.
     *
     * @return array<string, mixed>
     */
    protected function resolveProps(): array
    {
        $props = parent::resolveProps();

        $status = $props['status'] ?? null;

        if (! is_string($status)) {
            return $props;
        }

        if (! isset($props['color'])) {
            $props['color'] = $status;
        }

        if (! isset($props['icon']) && isset(self::STATUS_ICONS[$status])) {
            $props['icon'] = self::STATUS_ICONS[$status];
        }

        if (isset(self::STATUS_ICONS[$status])) {
            $props['statusLabel'] = self::chrome("schemas.callout_status_{$status}");
        }

        return $props;
    }

    protected function type(): string
    {
        return 'callout';
    }
}
