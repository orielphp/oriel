<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Closure;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Concerns\HasContainerIcon;
use Oriel\Oriel\Schema\Concerns\ResolvesChrome;

/**
 * A tinted block that says something about the content beside it (ADR-0086):
 * v5's Callout, built on the container chrome Section ships.
 *
 * `status()` TAKES ANY STRING, and that is v5's contract rather than a
 * loosening of it. v5 types it `string | Closure | null`, keeps
 * `danger()`/`info()`/`success()`/`warning()` as convenience shortcuts, and
 * uses the four names only to pick a DEFAULT ICON and a colour; an
 * unrecognised status still renders. Oriel matches, which is also what
 * ADR-0008 and ADR-0010 already decided for `color()`: core validates no
 * colour name, the wire stays tolerant, and the renderer degrades.
 *
 * THE CONSUMER'S OWN NAME FOR THE LARGEST VARIANT IS `error`, NOT `danger`,
 * and no alias is shipped for it. The measured demand is 252 alert-variant
 * occurrences across 101 files in the trial consumer, whose shared type is
 * `AlertLevel = 'info' | 'warning' | 'error'`, and `alert-error` is the
 * largest single variant at 86. An `error` alias in core would put a name in
 * Oriel's vocabulary that v5 has not got, and would set a precedent for
 * per-consumer aliases in a package that has refused them everywhere else.
 * The translation belongs in an application-side factory (ADR-0077), and
 * `docs/04-components/11-callout.md` shows the one.
 */
final class Callout extends Component
{
    use HasContainerIcon;
    use ResolvesChrome;

    /**
     * The default icon per status, the Oriel registry's names for the four
     * heroicons v5 resolves in `Callout::getIcon()`.
     */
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

    /**
     * The callout's surface colour, from the shared vocabulary (ADR-0008,
     * ADR-0010). `gray` is the default and is omitted, which is the same
     * canonical rule Action and Badge use around their own default of
     * `primary`; the default differs because v5's does
     * (`Callout::toEmbeddedHtml()` reads `getColor() ?? 'gray'`).
     *
     * An explicit colour WINS over the one a status implies, as in v5.
     */
    public function color(string|Closure $color): static
    {
        return $this->propUnlessResolved('color', $color, 'gray');
    }

    /**
     * The callout's status. Any string is accepted; the four v5 names below
     * additionally carry a default icon and a screen-reader announcement.
     */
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
     * Content under the callout's text, typically actions (v5's `actions()`
     * writes the same region; see there).
     *
     * @param  array<Component>  $components
     */
    public function footer(array $components): static
    {
        return $this->slot('footer', $components);
    }

    /**
     * Actions under the callout's text. v5's other name for footer(): its own
     * `actions()` delegates to `footerActions()`, which its `setUp()` resolves
     * into the footer schema. Alignment is `Flex::align()` in Oriel, so the
     * separate `footerActionsAlignment()` has nothing left to do — with the
     * caveat the Section carries in full: a flex item grows by default, so an
     * action being aligned needs `grow(false)` or there is no free space to
     * align it in.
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
     * controls(), by the same delegation its `setUp()` performs.
     *
     * @param  array<Component>  $components
     */
    public function controlActions(array $components): static
    {
        return $this->controls($components);
    }

    /**
     * The status resolves into three separate wire facts, server-side, exactly
     * where v5 resolves them: the surface colour it implies when no explicit
     * colour was set, the default icon it implies when no explicit icon was
     * set, and the announcement a screen reader needs because colour and icon
     * carry the status for everyone else.
     *
     * A status outside the four resolves none of the three, which is v5's own
     * behaviour: its `getIcon()` match falls through to null, and it drops the
     * label rather than announcing an unresolved translation key.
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
