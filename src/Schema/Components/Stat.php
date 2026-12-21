<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Concerns\CanPoll;
use Oriel\Oriel\Schema\Concerns\CanReceiveExtraAttributes;
use Oriel\Oriel\Schema\Concerns\Display\HasDisplayInteraction;
use Oriel\Oriel\Schema\Concerns\Display\HasTextIcon;
use Oriel\Oriel\Schema\Concerns\Display\StylesDisplayText;
use Oriel\Oriel\Schema\Enums\IconPosition;
use Oriel\Oriel\Schema\Support\PlaceholderScope;

/**
 * One stats tile: a label, a value, and optionally a description, icon, colour, link and
 * sparkline. There is no stats widget: use `Grid::make(3)->schema([Stat::make(...)])`. icon(),
 * color() and url() come from the shared display concerns.
 */
final class Stat extends Component
{
    use CanPoll;
    use CanReceiveExtraAttributes;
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

    /** Both required, as in v5: a tile with no value is not a tile. */
    #[\Override]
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

    /**
     * @throws InvalidArgumentException always
     */
    public function iconPosition(IconPosition|string $position): never
    {
        throw new InvalidArgumentException('A stat has no iconPosition(): Filament v5\'s Stat positions only its descriptionIcon(), and Oriel always draws the stat icon in the tile\'s corner. Pass the position to descriptionIcon() instead.');
    }

    public function description(string|Closure|null $description): static
    {
        $this->description = $description;

        return $this;
    }

    /** Defaults to After, where the value's icon defaults to Before, as in v5. */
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

    /** @internal Whether a description line is declared, read without resolving it. */
    public function hasDescription(): bool
    {
        return $this->description !== null;
    }

    /** @internal Whether a sparkline is declared, read without resolving it. */
    public function hasChart(): bool
    {
        return $this->chart !== null;
    }

    /**
     * Drawn by Chart.js with an `aria-hidden` canvas, as in v5, since the label and value carry the
     * information. An empty list is refused.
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

    /** Falls back to the stat's own colour. */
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

    /** No record, so a {key} placeholder is refused. */
    protected function urlPlaceholderScope(): PlaceholderScope
    {
        return PlaceholderScope::Standalone;
    }

    /**
     * The shared concerns defer closures to per-record resolution; a stat has no record, so every
     * closure resolves here first.
     *
     * @return array<string, mixed>
     */
    #[\Override]
    protected function resolveProps(): array
    {
        $configured = [$this->badge, $this->color, $this->icon, $this->iconColor, $this->url];

        try {
            return $this->resolveStatProps();
        } finally {
            // The shared concerns read these properties, so they hold the resolved answers only while this pass runs.
            [$this->badge, $this->color, $this->icon, $this->iconColor, $this->url] = $configured;
        }
    }

    /** @return array<string, mixed> */
    private function resolveStatProps(): array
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

    /** A stat's only identity is its label. */
    protected function stateKey(): string
    {
        return is_string($this->statLabel) ? $this->statLabel : 'stat';
    }

    #[\Override]
    protected function selfInjectionName(): string
    {
        return 'stat';
    }

    #[\Override]
    protected function type(): string
    {
        return 'stat';
    }
}
