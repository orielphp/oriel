<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Concerns\CanBeCollapsed;
use Oriel\Oriel\Schema\Concerns\CanPoll;

/**
 * A heading, an optional description and a data blob for Chart.js. A declarative builder rather
 * than v5's class to extend (there is no component lifecycle here), with `chartType()` in place of
 * v5's per-type subclasses, each of which carries `@deprecated Extend ChartWidget instead` and
 * overrides only `getType()`. Unlike v5, the data shape is validated at construction.
 */
final class Chart extends Component
{
    use CanBeCollapsed;
    use CanPoll;

    /**
     * v5's eight, verbatim. `scatter` and `bubble` plot point objects and carry
     * no labels; the other six plot a value per label.
     */
    private const array TYPES = ['bar', 'line', 'pie', 'doughnut', 'polarArea', 'radar', 'scatter', 'bubble'];

    private const array POINT_TYPES = ['scatter', 'bubble'];

    protected string $chartType = 'bar';

    /** @var list<string> */
    protected array $labels = [];

    /** @var list<array<string, mixed>> */
    protected array $datasets = [];

    protected string|Closure|null $description = null;

    protected ?string $maxHeight = null;

    private string|Closure|null $emptyStateHeading = null;

    private string|Closure|null $emptyStateDescription = null;

    private string|Closure|null $emptyStateIcon = null;

    /**
     * Null is the screen-reader default, so the state is genuinely three-valued
     * rather than a boolean with an interesting false.
     */
    protected ?bool $dataTable = null;

    /** @var array<string, mixed> */
    protected array $options = [];

    public static function make(?string $heading = null): static
    {
        if ($heading === null) {
            throw new InvalidArgumentException('A chart must be headed: the heading is the canvas\'s accessible name, and a canvas has no other.');
        }

        $chart = self::instantiate();
        $chart->prop('heading', $heading);
        $chart->configure();

        return $chart;
    }

    /** Not `type()`: that is every Component's protocol node-type hook. */
    public function chartType(string $type): static
    {
        if (! in_array($type, self::TYPES, true)) {
            throw new InvalidArgumentException(sprintf(
                'Unknown chart type "%s"; expected one of %s.',
                $type,
                implode(', ', self::TYPES),
            ));
        }

        $this->chartType = $type;

        return $this;
    }

    /**
     * Typed wide so the element check below is a real runtime guard.
     *
     * @param  array<array-key, mixed>  $labels
     */
    public function labels(array $labels): static
    {
        $clean = [];

        foreach ($labels as $label) {
            if (! is_string($label) && ! is_int($label) && ! is_float($label)) {
                throw new InvalidArgumentException('A chart label is a string or a number.');
            }

            $clean[] = (string) $label;
        }

        $this->labels = $clean;

        return $this;
    }

    /**
     * Repeat for a multi-series chart; call order is legend order. `options` are Chart.js dataset
     * options (`type`, `fill`, `yAxisID` and so on) for one series, which is how a mixed, area or
     * dual axis chart is drawn. They sit under the keys this method maps, so `label`, `data` and
     * the colours it sets win.
     *
     * @param  array<array-key, mixed>  $data
     * @param  array<string, mixed>  $options
     */
    public function dataset(string $label, array $data, ?string $color = null, array $options = []): static
    {
        $dataset = ['label' => $label, 'data' => array_values($data)];

        if ($color !== null) {
            $dataset['color'] = $color;
        }

        if ($options !== []) {
            $dataset['options'] = $options;
        }

        $this->datasets[] = $dataset;

        return $this;
    }

    public function description(string|Closure|null $description): static
    {
        $this->description = $description;

        return $this;
    }

    /** v5's empty-state actions are not built: nothing has asked for them. */
    public function emptyStateHeading(string|Closure $heading): static
    {
        $this->emptyStateHeading = $heading;

        return $this;
    }

    /** @see self::emptyStateHeading() */
    public function emptyStateDescription(string|Closure $description): static
    {
        $this->emptyStateDescription = $description;

        return $this;
    }

    /** No server default (v5 falls back to an outlined X). */
    public function emptyStateIcon(string|Closure $icon): static
    {
        $this->emptyStateIcon = $icon;

        return $this;
    }

    public function maxHeight(?string $maxHeight): static
    {
        $this->maxHeight = $maxHeight;

        return $this;
    }

    /**
     * Three states. Unset: a screen-reader-only table. `dataTable()`: a visible `<details>`.
     * `dataTable(false)`: removed, and the author owes the canvas an equivalent. A string on the
     * wire, because Vue coerces an absent boolean prop to `false`.
     */
    public function dataTable(bool $visible = true): static
    {
        $this->dataTable = $visible;

        return $this;
    }

    /**
     * Merged over the renderer's defaults. JSON only, unlike v5's RawJs, so the prop cannot carry
     * executable source.
     *
     * @param  array<string, mixed>  $options
     */
    public function options(array $options): static
    {
        $this->options = $options;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    protected function resolveProps(): array
    {
        $props = parent::resolveProps();

        $this->assertData();

        $props['type'] = $this->chartType;
        $props['datasets'] = $this->datasets;

        if ($this->labels !== []) {
            $props['labels'] = $this->labels;
        }

        $description = $this->evaluate($this->description);

        if (is_string($description) && $description !== '') {
            $props['description'] = $description;
        }

        if ($this->maxHeight !== null) {
            $props['maxHeight'] = $this->maxHeight;
        }

        if ($this->dataTable !== null) {
            $props['dataTable'] = $this->dataTable ? 'visible' : 'none';
        }

        if ($this->options !== []) {
            $props['options'] = $this->options;
        }

        // The heading is the author's override only; the localized default already
        // travels unconditionally in translations.no_data, so it is minimised away when unset
        $emptyStateHeading = $this->evaluate($this->emptyStateHeading);

        if (is_string($emptyStateHeading) && $emptyStateHeading !== '') {
            $props['emptyStateHeading'] = $emptyStateHeading;
        }

        $emptyStateDescription = $this->evaluate($this->emptyStateDescription);

        if (is_string($emptyStateDescription) && $emptyStateDescription !== '') {
            $props['emptyStateDescription'] = $emptyStateDescription;
        }

        $emptyStateIcon = $this->evaluate($this->emptyStateIcon);

        if (is_string($emptyStateIcon) && $emptyStateIcon !== '') {
            $props['emptyStateIcon'] = $emptyStateIcon;
        }

        $props['translations'] = $this->tableChrome();

        return $props + $this->pollProps();
    }

    /**
     * Emitted even under dataTable(false), so the wire's shape never depends on the request's
     * language.
     *
     * @return array<string, string>
     */
    private function tableChrome(): array
    {
        return [
            'data_table' => $this->chrome('widgets.chart_data_table'),
            'label' => $this->chrome('widgets.chart_label'),
            'point' => $this->chrome('widgets.chart_point'),
            'value' => $this->chrome('widgets.chart_value'),
            'no_data' => $this->chrome('widgets.chart_no_data'),
            'series' => $this->chrome('widgets.chart_series'),
        ];
    }

    /**
     * Past v5: a series that does not line up with its axis draws a plausible picture of the wrong
     * thing.
     */
    private function assertData(): void
    {
        if ($this->datasets === []) {
            throw new InvalidArgumentException(sprintf(
                'The chart "%s" declares no dataset; call dataset($label, $data) at least once.',
                $this->headingForMessage(),
            ));
        }

        $plotsPoints = in_array($this->chartType, self::POINT_TYPES, true);

        if (! $plotsPoints && $this->labels === []) {
            throw new InvalidArgumentException(sprintf(
                'The chart "%s" is a "%s" chart, which plots one value per label, but declares no labels().',
                $this->headingForMessage(),
                $this->chartType,
            ));
        }

        // A chart with nothing to plot at all is legal (draws the empty state); what
        // is still refused is a MIX, one series with points beside one without
        $empty = array_filter($this->datasets, static fn (array $dataset): bool => ! is_array($dataset['data']) || $dataset['data'] === []);

        if (count($empty) === count($this->datasets)) {
            return;
        }

        foreach ($this->datasets as $dataset) {
            $data = $dataset['data'];

            if (! is_array($data) || $data === []) {
                throw new InvalidArgumentException(sprintf(
                    'The dataset "%s" on chart "%s" carries no data while its siblings do. A chart whose series are ALL empty draws its empty state; one empty series beside a full one plots a picture of the wrong thing.',
                    is_string($dataset['label']) ? $dataset['label'] : '',
                    $this->headingForMessage(),
                ));
            }

            $plotsPoints ? $this->assertPoints($dataset) : $this->assertValues($dataset);
        }
    }

    /**
     * @param  array<string, mixed>  $dataset
     */
    private function assertValues(array $dataset): void
    {
        $data = is_array($dataset['data']) ? $dataset['data'] : [];
        $label = is_string($dataset['label']) ? $dataset['label'] : '';

        if (count($data) !== count($this->labels)) {
            throw new InvalidArgumentException(sprintf(
                'The dataset "%s" on chart "%s" has %d values against %d labels; a "%s" chart plots one value per label.',
                $label,
                $this->headingForMessage(),
                count($data),
                count($this->labels),
                $this->chartType,
            ));
        }

        foreach ($data as $value) {
            if (! is_int($value) && ! is_float($value) && $value !== null) {
                throw new InvalidArgumentException(sprintf(
                    'The dataset "%s" on chart "%s" holds a non-numeric value; a gap is expressed as null.',
                    $label,
                    $this->headingForMessage(),
                ));
            }
        }
    }

    /**
     * @param  array<string, mixed>  $dataset
     */
    private function assertPoints(array $dataset): void
    {
        $data = is_array($dataset['data']) ? $dataset['data'] : [];
        $label = is_string($dataset['label']) ? $dataset['label'] : '';
        $keys = $this->chartType === 'bubble' ? ['x', 'y', 'r'] : ['x', 'y'];

        foreach ($data as $point) {
            if (! is_array($point)) {
                throw new InvalidArgumentException(sprintf(
                    'The dataset "%s" on chart "%s" must hold {%s} points for a "%s" chart.',
                    $label,
                    $this->headingForMessage(),
                    implode(', ', $keys),
                    $this->chartType,
                ));
            }

            foreach ($keys as $key) {
                if (! array_key_exists($key, $point) || (! is_int($point[$key]) && ! is_float($point[$key]))) {
                    throw new InvalidArgumentException(sprintf(
                        'A point in dataset "%s" on chart "%s" is missing a numeric "%s".',
                        $label,
                        $this->headingForMessage(),
                        $key,
                    ));
                }
            }
        }
    }

    private function headingForMessage(): string
    {
        $heading = $this->propValue('heading');

        return is_string($heading) ? $heading : '';
    }

    protected function type(): string
    {
        return 'chart';
    }
}
