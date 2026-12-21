<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Tabs\Tab;
use Oriel\Oriel\Schema\Concerns\CanBeDisabled;
use Oriel\Oriel\Schema\Concerns\CanReceiveExtraAttributes;
use Oriel\Oriel\Schema\Concerns\HasInlineLabel;
use Oriel\Oriel\Schema\Concerns\HasLabel;
use Oriel\Oriel\Schema\Support\GridVocabulary;

/**
 * The label names the tablist (the APG pattern requires one) and travels as its aria-label. Only
 * Tab children: another component would have no trigger and vanish. The hidden-tab error marking
 * is renderer-side.
 */
final class Tabs extends Component
{
    use CanBeDisabled;
    use CanReceiveExtraAttributes;
    use HasInlineLabel;
    use HasLabel;

    /** @var int|non-empty-array<string, int>|null */
    private int|array|null $tabColumns = null;

    #[\Override]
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
     * Each tab gains a label-derived node key when it has none, so the renderer can activate it.
     * Typed as Component because the runtime guard is the contract.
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
     * The grid every tab lays its content out in, v5's. A tab is one column unless this or the
     * tab's own columns() says otherwise, and the tab's own wins.
     *
     * @param  int|array<string, int|null>  $columns
     */
    public function columns(int|array $columns = 2): static
    {
        $this->tabColumns = GridVocabulary::normalizeColumns($columns);

        return $this;
    }

    /** 1-indexed, as in v5; 1 is the default and omitted. */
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

    /** Contained by default, as in v5, so only `contained(false)` is emitted. */
    public function contained(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('contained', $condition, true);
    }

    /**
     * Also switches the ARIA to the vertical tabs pattern: `aria-orientation="vertical"` and
     * Up/Down roving.
     */
    public function vertical(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('vertical', $condition, false);
    }

    /** Scrolls by default, as in v5; `scrollable(false)` wraps instead. */
    public function scrollable(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('scrollable', $condition, true);
    }

    /** Refused: the label names the whole tablist and the renderer always draws it. */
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
     * The error marker's text is always emitted, since whether a tab will carry an error is
     * unknown here; it reaches the trigger through aria-describedby (ARIA 1.2 deprecates
     * aria-invalid on a tab).
     *
     * @return array<string, mixed>
     */
    #[\Override]
    protected function resolveProps(): array
    {
        $props = parent::resolveProps();

        foreach ($this->componentChildren() as $tab) {
            if ($tab instanceof Tab) {
                $tab->assertIsLayoutTab();
                $tab->inheritColumns($this->tabColumns);
            }
        }

        $props['translations'] = ['hasErrors' => $this->chrome('forms.tab_has_errors')];

        return $props;
    }

    #[\Override]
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

    /** An empty name is refused; null turns persistence off. */
    private function assertQueryStringKey(?string $key): ?string
    {
        if ($key === '') {
            throw new InvalidArgumentException('The tab query-string parameter name cannot be empty; pass null to stop persisting.');
        }

        return $key;
    }
}
