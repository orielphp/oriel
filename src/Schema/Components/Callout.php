<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Concerns\CanReceiveExtraAttributes;
use Oriel\Oriel\Schema\Concerns\HasContainerIcon;
use Oriel\Oriel\Schema\Concerns\ResolvesChrome;

/**
 * On Section's container chrome. status() takes one of the four names v5 gives an icon, a
 * colour and an announcement: `danger`, `info`, `success` and `warning`. Anything else is
 * refused, and there is no `error` alias for "danger".
 */
final class Callout extends Component
{
    use CanReceiveExtraAttributes;
    use HasContainerIcon;
    use ResolvesChrome;

    /** The icon names for the four heroicons v5 uses per status. */
    private const STATUS_ICONS = [
        'danger' => 'circle-x',
        'info' => 'info',
        'success' => 'circle-check',
        'warning' => 'circle-alert',
    ];

    private bool $hasColor = false;

    #[\Override]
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
        $this->hasColor = true;

        return $this->propUnlessResolved('color', $color, 'gray');
    }

    /** One of the four names, each with a default icon, colour and screen-reader announcement. */
    public function status(string|Closure $status): static
    {
        return $this->prop('status', $status instanceof Closure ? $status : self::assertStatus($status));
    }

    private static function assertStatus(string $status): string
    {
        if (! isset(self::STATUS_ICONS[$status])) {
            throw new InvalidArgumentException(sprintf(
                'Unknown callout status "%s"; expected one of %s.%s',
                $status,
                implode(', ', array_keys(self::STATUS_ICONS)),
                $status === 'error' ? ' There is no "error" alias; use "danger".' : '',
            ));
        }

        return $status;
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
     * Actions pinned to the callout's top corner. v5's other name for controls().
     *
     * @param  array<Component>  $components
     */
    public function controlActions(array $components): static
    {
        return $this->controls($components);
    }

    /**
     * A status resolves server side into its implied colour and icon (when unset) and a
     * screen-reader announcement, since colour and icon carry it for sighted readers.
     *
     * @return array<string, mixed>
     */
    #[\Override]
    protected function resolveProps(): array
    {
        $props = parent::resolveProps();

        $status = $props['status'] ?? null;

        if ($status === null) {
            unset($props['status']);

            return $props;
        }

        if (! is_string($status)) {
            throw new InvalidArgumentException(sprintf('A status() closure must resolve to a status name or null, got %s.', get_debug_type($status)));
        }

        self::assertStatus($status);

        if (! $this->hasColor) {
            $props['color'] = $status;
        }

        if (! isset($props['icon'])) {
            $props['icon'] = self::STATUS_ICONS[$status];
        }

        $props['statusLabel'] = self::chrome("schemas.callout_status_{$status}");

        return $props;
    }

    #[\Override]
    protected function type(): string
    {
        return 'callout';
    }
}
