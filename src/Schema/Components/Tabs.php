<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Tabs\Tab;
use Oriel\Oriel\Schema\Concerns\HasLabel;

/**
 * A tabbed container (ADR-0032 T1), mirroring the verified Filament v5
 * Tabs::make(?string $label)->tabs([Tab::make(...)]).
 *
 * The label names the tab list itself: the APG tabs pattern requires a tablist
 * to carry an accessible name, and Oriel has no visible label element for one,
 * so the label rides to the renderer as the aria-label.
 *
 * Children are Tab nodes and nothing else. A Tabs whose child is any other
 * component is author misuse and fails at construction (ADR-0002's children
 * discipline), in the same spirit as ActionGroup's nesting cap: a non-Tab child
 * has no trigger to render and would silently vanish from the tab list.
 *
 * The hidden-tab error contract (T2) is entirely renderer-side. Nothing about
 * validation reaches the wire, because the error bag is already on the client
 * by the time a form has failed; see ADR-0032 T2.
 */
final class Tabs extends Component
{
    use HasLabel;

    public static function make(?string $label = null): static
    {
        $tabs = self::instantiate();

        if ($label !== null) {
            $tabs->label($label);
        }

        $tabs->configure();

        return $tabs;
    }

    /**
     * The tabs, Filament's name for what is the default slot underneath. Each
     * entry gains a label-derived node key when it has none, so the renderer
     * always has a stable identity to activate by.
     *
     * Typed as the base component rather than as Tab on purpose: the runtime
     * guard below is the real contract, and narrowing the docblock would make
     * static analysis assume the guard is dead while an untyped caller could
     * still reach it.
     *
     * @param  array<Component>  $tabs
     */
    public function tabs(array $tabs): static
    {
        foreach ($tabs as $tab) {
            if (! $tab instanceof Tab) {
                throw new InvalidArgumentException(sprintf(
                    'A tabs component accepts only Tab children, but a %s was given; wrap it in a Tab.',
                    get_debug_type($tab),
                ));
            }

            $tab->defaultKeyFromLabel();
        }

        return $this->schema($tabs);
    }

    /**
     * The tab active on first render, as Filament's 1-indexed position.1 is
     * the default and is omitted per canonical form; the renderer applies the
     * same default from its side.
     */
    public function activeTab(int|Closure $activeTab): static
    {
        if (! $activeTab instanceof Closure) {
            $this->assertPosition($activeTab);

            return $this->propUnless('activeTab', $activeTab, 1);
        }

        /** @return int */
        $resolveActiveTab = function () use ($activeTab): int {
            $resolved = $this->evaluate($activeTab);

            if (! is_int($resolved)) {
                throw new InvalidArgumentException('An activeTab() closure must resolve to an integer position.');
            }

            $this->assertPosition($resolved);

            return $resolved;
        };

        return $this->propUnlessResolved('activeTab', $resolveActiveTab, 1);
    }

    /**
     * Whether the tab panels sit on a bordered surface. Filament's own default
     * is contained, so `true` is the wire default and only contained(false) is
     * emitted.
     */
    public function contained(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('contained', $condition, true);
    }

    /**
     * A vertical tab list beside the panels rather than above them. This also
     * changes the widget's ARIA contract, which the renderer carries:
     * aria-orientation becomes vertical and the roving arrow keys become Up and
     * Down (the APG tabs pattern's vertical variant).
     */
    public function vertical(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('vertical', $condition, false);
    }

    /**
     * Whether an overflowing tab list scrolls. Filament's default is to scroll,
     * so `true` is the wire default; scrollable(false) lets the list wrap
     * instead of introducing a horizontal scroll region.
     */
    public function scrollable(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('scrollable', $condition, true);
    }

    /**
     * Opt in to reproducing the active tab from the URL (ADR-0032 T3), the v5
     * name and the v5 shape: the argument is the query-string parameter name,
     * and the value written is the active tab's node key. Which tab you are
     * looking at is navigational state, so it belongs in the URL rather than in
     * the localStorage carve-out ADR-0025 opened for view preferences.
     */
    /**
     * Refused: this label names the tablist itself, the visible grouping
     * affordance for the whole tabbed container, unlike a form field's label
     * which sits beside its own control. Suppressing it server side while the
     * renderer keeps drawing it regardless would put the wire and the render
     * out of step with each other.
     */
    public function hiddenLabel(bool|Closure $condition = true): static
    {
        throw new InvalidArgumentException('hiddenLabel() has no renderer support on a tabs container: its label is the visible grouping affordance for the tablist, and the renderer keeps drawing it regardless, so suppressing it server side would put the wire and the render out of step.');
    }

    public function persistTabInQueryString(string|Closure|null $key = 'tab'): static
    {
        if (! $key instanceof Closure) {
            return $this->propUnless('tabQueryStringKey', $this->assertQueryStringKey($key), null);
        }

        /** @return string|null */
        $resolveKey = function () use ($key): ?string {
            $resolved = $this->evaluate($key);

            if ($resolved !== null && ! is_string($resolved)) {
                throw new InvalidArgumentException('A persistTabInQueryString() closure must resolve to a string or null.');
            }

            return $this->assertQueryStringKey($resolved);
        };

        return $this->propUnlessResolved('tabQueryStringKey', $resolveKey, null);
    }

    /**
     * The error marker's accessible text is node owned chrome (ADR-0014):
     * always emitted, because whether any tab will carry an error is unknowable
     * at serialization, so the locale's copy has to be on the wire before it is
     * needed. It reaches the trigger through aria-describedby, since ARIA 1.2
     * deprecates aria-invalid on role="tab" (ADR-0032 T2).
     *
     * @return array<string, mixed>
     */
    protected function resolveProps(): array
    {
        $props = parent::resolveProps();

        $props['translations'] = ['hasErrors' => $this->chrome('forms.tab_has_errors')];

        return $props;
    }

    protected function type(): string
    {
        return 'tabs';
    }

    private function assertPosition(int $position): void
    {
        if ($position < 1) {
            throw new InvalidArgumentException(sprintf('activeTab() is a 1-indexed position, so %d is not a tab.', $position));
        }
    }

    /**
     * An empty parameter name would write a nameless query parameter, so it is
     * rejected rather than silently normalised; null is the documented way to
     * turn persistence back off.
     */
    private function assertQueryStringKey(?string $key): ?string
    {
        if ($key === '') {
            throw new InvalidArgumentException('The tab query-string parameter name cannot be empty; pass null to stop persisting.');
        }

        return $key;
    }
}
