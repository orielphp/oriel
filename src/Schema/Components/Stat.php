<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Concerns\CanPoll;
use Oriel\Oriel\Schema\Concerns\Display\HasDisplayInteraction;
use Oriel\Oriel\Schema\Concerns\Display\HasTextIcon;
use Oriel\Oriel\Schema\Concerns\Display\StylesDisplayText;
use Oriel\Oriel\Schema\Enums\IconPosition;
use Oriel\Oriel\Schema\Support\PlaceholderScope;

/**
 * One tile of a stats overview (ADR-0059): a label, a value, and optionally a
 * description, an icon, a colour, a link and a trend sparkline.
 *
 * v5's `Filament\Widgets\StatsOverviewWidget\Stat` also extends a schema
 * Component, so this is the same decomposition rather than a reshaping. What is
 * NOT reproduced is the widget wrapping it: v5's `StatsOverviewWidget` is a
 * `Section` with a computed column count and `contained(false)`, which in Oriel
 * is `Grid::make(3)->schema([Stat::make(...), ...])` with each tile drawing its
 * own card. That zero-node outcome is the finding, not an omission (ADR-0059
 * D3), and it is why there is no `stats-overview` type beside this one.
 *
 * The tuners join the ADR-0049 shared display concerns rather than restating
 * them (D5): `icon()` is `HasTextIcon`'s, `color()` is `StylesDisplayText`'s,
 * and `url()` is `HasDisplayInteraction`'s. Only what v5 declares locally on
 * Stat is declared here.
 */
final class Stat extends Component
{
    use CanPoll;
    use HasDisplayInteraction;
    use HasTextIcon;
    use StylesDisplayText;

    protected string|Closure|null $statLabel = null;

    protected string|int|float|Closure|null $statValue = null;

    protected string|Closure|null $description = null;

    protected string|Closure|null $descriptionIcon = null;

    protected IconPosition $descriptionIconPosition = IconPosition::After;

    protected string|Closure|null $descriptionColor = null;

    /** @var list<int|float>|Closure|null */
    protected array|Closure|null $chart = null;

    protected string|Closure|null $chartColor = null;

    /**
     * v5 takes both positionally and requires both, which is the one place a
     * Stat differs from every other component's `make(?string $name)`: a tile
     * with no value is not a tile.
     */
    public static function make(?string $label = null, string|int|float|Closure|null $value = null): static
    {
        if ($label === null) {
            throw new InvalidArgumentException('A stat must be labelled: Stat::make($label, $value).');
        }

        $stat = self::instantiate();
        $stat->statLabel = $label;
        $stat->statValue = $value;
        $stat->configure();

        return $stat;
    }

    public function label(string|Closure $label): static
    {
        $this->statLabel = $label;

        return $this;
    }

    public function value(string|int|float|Closure|null $value): static
    {
        $this->statValue = $value;

        return $this;
    }

    /** The supporting line beneath the value, Filament's description(). */
    public function description(string|Closure|null $description): static
    {
        $this->description = $description;

        return $this;
    }

    /**
     * An icon beside the description, sharing v5's one-call signature. Its
     * default position is After, where the value's own icon defaults to Before:
     * both are v5's defaults and the asymmetry is v5's, not a slip.
     */
    public function descriptionIcon(string|Closure|null $icon, IconPosition|string|null $position = null): static
    {
        $this->descriptionIcon = $icon;

        if ($position !== null) {
            $this->descriptionIconPosition = $position instanceof IconPosition
                ? $position
                : IconPosition::from($position);
        }

        return $this;
    }

    public function descriptionColor(string|Closure|null $color): static
    {
        $this->descriptionColor = $color;

        return $this;
    }

    /**
     * The trend sparkline, a flat list of numbers. v5 renders it through
     * Chart.js and marks the canvas `aria-hidden`, calling it decorative,
     * because the label and value already carry the information; Oriel does
     * both the same way (ADR-0059 D1).
     *
     * An empty list is refused rather than rendered as a blank canvas: a chart
     * of nothing is an authoring mistake, and v5's own `chart()` no-ops on null
     * without ever saying so.
     *
     * @param  list<int|float>|Closure|null  $chart
     */
    public function chart(array|Closure|null $chart): static
    {
        if (is_array($chart)) {
            self::assertChartValues($chart);
        }

        $this->chart = $chart;

        return $this;
    }

    /** The sparkline's colour, falling back to the stat's own colour. */
    public function chartColor(string|Closure|null $color): static
    {
        $this->chartColor = $color;

        return $this;
    }

    /**
     * @param  array<array-key, mixed>  $chart
     * @return list<int|float>
     */
    private static function assertChartValues(array $chart): array
    {
        if ($chart === []) {
            throw new InvalidArgumentException('A stat chart needs at least one value; pass null to omit the sparkline entirely.');
        }

        foreach ($chart as $value) {
            if (! is_int($value) && ! is_float($value)) {
                throw new InvalidArgumentException('A stat chart is a flat list of numbers.');
            }
        }

        return array_values($chart);
    }

    /**
     * A stat resolves against nothing, so a {key} placeholder in its url has
     * no record to substitute and is refused (ADR-0059 D5).
     */
    protected function urlPlaceholderScope(): PlaceholderScope
    {
        return PlaceholderScope::Standalone;
    }

    /**
     * The shared concerns defer a Closure to per-record resolution, because
     * their other consumers have a record. This one does not, so every Closure
     * is an ordinary ADR-0017 serialization-time closure and is resolved BEFORE
     * the shared emitters run: assignment is idempotent, since `evaluate()`
     * returns a non-Closure unchanged.
     *
     * @return array<string, mixed>
     */
    protected function resolveProps(): array
    {
        $this->badge = (bool) $this->evaluate($this->badge);
        $this->color = $this->stringOrNull($this->evaluate($this->color));
        $this->icon = $this->stringOrNull($this->evaluate($this->icon));
        $this->iconColor = $this->stringOrNull($this->evaluate($this->iconColor));
        $this->url = $this->stringOrNull($this->evaluate($this->url));

        if (is_string($this->url)) {
            $this->urlPlaceholderScope()->assert($this->url);
        }

        $label = $this->evaluate($this->statLabel);
        $value = $this->evaluate($this->statValue);

        $props = ['label' => is_string($label) ? $label : '', 'value' => $this->scalarValue($value)];

        $description = $this->evaluate($this->description);

        if (is_string($description) && $description !== '') {
            $props['description'] = $description;
        }

        $descriptionIcon = $this->evaluate($this->descriptionIcon);

        if (is_string($descriptionIcon) && $descriptionIcon !== '') {
            $props['descriptionIcon'] = $descriptionIcon;

            if ($this->descriptionIconPosition !== IconPosition::After) {
                $props['descriptionIconPosition'] = $this->descriptionIconPosition->value;
            }
        }

        $descriptionColor = $this->evaluate($this->descriptionColor);

        if (is_string($descriptionColor)) {
            $props['descriptionColor'] = $descriptionColor;
        }

        $chart = $this->evaluate($this->chart);

        if (is_array($chart)) {
            $props['chart'] = self::assertChartValues($chart);

            $chartColor = $this->evaluate($this->chartColor);

            if (is_string($chartColor)) {
                $props['chartColor'] = $chartColor;
            }
        }

        return $props
            + $this->textStyleProps()
            + $this->textIconProps()
            + $this->displayInteractionProps()
            + $this->pollProps();
    }

    private function scalarValue(mixed $value): string|int|float
    {
        return is_int($value) || is_float($value) ? $value : (string) (is_scalar($value) ? $value : '');
    }

    /**
     * The exclusivity guard names the component in its message; a stat is named
     * by the label its author wrote, which is the only identity it has.
     */
    protected function stateKey(): string
    {
        return is_string($this->statLabel) ? $this->statLabel : 'stat';
    }

    protected function selfInjectionName(): string
    {
        return 'stat';
    }

    protected function type(): string
    {
        return 'stat';
    }
}
