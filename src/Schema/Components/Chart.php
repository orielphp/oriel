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
 * than v5's class to extend (there is no component lifecycle here), with `chartType()` in place
 * of v5's per-type subclasses, which v5 deprecates and which override only `getType()`. Labels,
 * series and options may be closures, which run only when the chart is drawn, as v5's `getData()`
 * and `getOptions()` run when the widget renders, so a lazy chart's queries never run for its
 * placeholder. The data shape is validated when the chart is drawn.
 */
final class Chart extends Component
{
    use CanBeCollapsed;
    use CanPoll;

    /**
     * `scatter` and `bubble` plot point objects and carry no labels; the other six plot a value per
     * label. All eight are v5's.
     */
    private const array TYPES = ['bar', 'line', 'pie', 'doughnut', 'polarArea', 'radar', 'scatter', 'bubble'];

    private const array POINT_TYPES = ['scatter', 'bubble'];

    protected string $chartType = 'bar';

    /** @var array<array-key, mixed>|Closure */
    protected array|Closure $labels = [];

    /** @var list<array{label: string, data: array<array-key, mixed>|Closure, color?: string, options?: array<string, mixed>}> */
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

    /** @var array<string, mixed>|Closure */
    protected array|Closure $options = [];

    #[\Override]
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
     * Typed wide so the element check is a real runtime guard.
     *
     * @param  array<array-key, mixed>|Closure  $labels
     */
    public function labels(array|Closure $labels): static
    {
        $this->labels = $labels instanceof Closure ? $labels : self::cleanLabels($labels);

        return $this;
    }

    /**
     * @param  array<array-key, mixed>  $labels
     * @return list<string>
     */
    private static function cleanLabels(array $labels): array
    {
        $clean = [];

        foreach ($labels as $label) {
            if (! is_string($label) && ! is_int($label) && ! is_float($label)) {
                throw new InvalidArgumentException('A chart label is a string or a number.');
            }

            $clean[] = (string) $label;
        }

        return $clean;
    }

    /**
     * Repeat for a multi-series chart; call order is legend order. `options` are Chart.js dataset
     * options (`type`, `fill`, `yAxisID` and so on) for one series, which is how a mixed, area or
     * dual axis chart is drawn. They sit under the keys this method maps, so `label`, `data` and
     * the colours it sets win.
     *
     * @param  array<array-key, mixed>|Closure  $data
     * @param  array<string, mixed>  $options
     */
    public function dataset(string $label, array|Closure $data, ?string $color = null, array $options = []): static
    {
        $dataset = ['label' => $label, 'data' => $data instanceof Closure ? $data : array_values($data)];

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

    /** Empty-state actions are not built: nothing has asked for them. */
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

    /** No server default. */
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
     * Merged over the renderer's defaults. JSON only, so the prop cannot carry executable source.
     *
     * @param  array<string, mixed>|Closure  $options
     */
    public function options(array|Closure $options): static
    {
        $this->options = $options;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    #[\Override]
    protected function resolveProps(): array
    {
        $props = parent::resolveProps();

        $labels = $this->evaluate($this->labels);
        $labels = self::cleanLabels(is_array($labels) ? $labels : []);
        $datasets = array_map(function (array $dataset): array {
            $data = $this->evaluate($dataset['data']);

            return array_replace($dataset, ['data' => is_array($data) ? array_values($data) : []]);
        }, $this->datasets);

        $this->assertData($labels, $datasets);

        $props['type'] = $this->chartType;
        $props['datasets'] = $datasets;

        if ($labels !== []) {
            $props['labels'] = $labels;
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

        $options = $this->evaluate($this->options);

        if (is_array($options) && $options !== []) {
            $props['options'] = $options;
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
     * A series that does not line up with its axis draws a plausible picture of the wrong thing.
     *
     * @param  list<string>  $labels
     * @param  list<array<string, mixed>>  $datasets
     */
    private function assertData(array $labels, array $datasets): void
    {
        if ($datasets === []) {
            throw new InvalidArgumentException(sprintf(
                'The chart "%s" declares no dataset; call dataset($label, $data) at least once.',
                $this->headingForMessage(),
            ));
        }

        $plotsPoints = in_array($this->chartType, self::POINT_TYPES, true);

        // A chart with nothing to plot at all is legal (draws the empty state); what
        // is still refused is a MIX, one series with points beside one without
        $empty = array_filter($datasets, static fn (array $dataset): bool => ! is_array($dataset['data']) || $dataset['data'] === []);

        if (count($empty) === count($datasets)) {
            return;
        }

        if (! $plotsPoints && $labels === []) {
            throw new InvalidArgumentException(sprintf(
                'The chart "%s" is a "%s" chart, which plots one value per label, but declares no labels().',
                $this->headingForMessage(),
                $this->chartType,
            ));
        }

        foreach ($datasets as $dataset) {
            $data = $dataset['data'];

            if (! is_array($data) || $data === []) {
                throw new InvalidArgumentException(sprintf(
                    'The dataset "%s" on chart "%s" carries no data while its siblings do. A chart whose series are ALL empty draws its empty state; one empty series beside a full one plots a picture of the wrong thing.',
                    is_string($dataset['label']) ? $dataset['label'] : '',
                    $this->headingForMessage(),
                ));
            }

            $plotsPoints ? $this->assertPoints($dataset) : $this->assertValues($dataset, $labels);
        }
    }

    /**
     * @param  array<string, mixed>  $dataset
     * @param  list<string>  $labels
     */
    private function assertValues(array $dataset, array $labels): void
    {
        $data = is_array($dataset['data']) ? $dataset['data'] : [];
        $label = is_string($dataset['label']) ? $dataset['label'] : '';

        if (count($data) !== count($labels)) {
            throw new InvalidArgumentException(sprintf(
                'The dataset "%s" on chart "%s" has %d values against %d labels; a "%s" chart plots one value per label.',
                $label,
                $this->headingForMessage(),
                count($data),
                count($labels),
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

    #[\Override]
    protected function type(): string
    {
        return 'chart';
    }
}
