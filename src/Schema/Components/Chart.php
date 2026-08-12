<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Concerns\CanPoll;

/**
 * A chart (ADR-0059): a heading, an optional description, and a data blob the
 * renderer hands to Chart.js.
 *
 * v5 models this as a class to extend (`ChartWidget` with an abstract
 * `getType()` and a `getData()` returning Chart.js's own `{datasets, labels}`
 * shape). Oriel models it as an ordinary declarative builder, because there is
 * no component lifecycle here to hang a template method off; the data is
 * assembled by whoever builds the page.
 *
 * THE EIGHT TYPE SUBCLASSES ARE NOT REPRODUCED, and that is v5's own direction
 * rather than a divergence: at v5.7.6 every one of `BarChartWidget`,
 * `LineChartWidget`, `PieChartWidget`, `DoughnutChartWidget`,
 * `PolarAreaChartWidget`, `RadarChartWidget`, `ScatterChartWidget` and
 * `BubbleChartWidget` carries `@deprecated Extend ChartWidget instead and
 * define the getType() method`, and each overrides nothing but `getType()`.
 * So `type()` is the whole vocabulary.
 *
 * Where Oriel goes past v5: v5 validates the data shape nowhere at all. It
 * memoizes `getData()`, JSON-encodes it into an Alpine attribute, and hands it
 * to Chart.js untouched, so a dataset shorter than its labels renders silently
 * wrong. Here the shape is checked at construction, because a chart that is
 * quietly missing its last three months is worse than one that refuses to
 * build.
 */
final class Chart extends Component
{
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

    /**
     * One of Chart.js's own type names, restricted to the eight v5 exposes.
     *
     * Named `chartType()` rather than `type()` because `type()` is the
     * protocol's own node-type hook on every Component (ADR-0002), so the two
     * cannot share a name. v5 has no fluent equivalent to collide with: it
     * declares an abstract `getType()` a subclass overrides, and its eight
     * type subclasses are all deprecated at v5.7.6.
     */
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
     * The category axis, one entry per value in every label-based dataset.
     *
     * Deliberately widened from `list<string>`: the value comes from author
     * code, so the element check below is a real runtime guard rather than a
     * tautology, the same reasoning `Page::regionNodes()` records.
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
     * A named series. Repeat the call for a multi-series chart; the order of
     * the calls is the order of the legend.
     *
     * Widened from `list` for the same reason `labels()` is: the value is
     * author-supplied, so `array_values()` here is a real renumbering of a
     * possibly-sparse array rather than a no-op on an already-packed list.
     *
     * @param  array<array-key, mixed>  $data
     */
    public function dataset(string $label, array $data, ?string $color = null): static
    {
        $dataset = ['label' => $label, 'data' => array_values($data)];

        if ($color !== null) {
            $dataset['color'] = $color;
        }

        $this->datasets[] = $dataset;

        return $this;
    }

    public function description(string|Closure|null $description): static
    {
        $this->description = $description;

        return $this;
    }

    /** A CSS length capping the canvas box, Filament's maxHeight(). */
    public function maxHeight(?string $maxHeight): static
    {
        $this->maxHeight = $maxHeight;

        return $this;
    }

    /**
     * How the ADR-0059 D6 long description is presented. Three states, and the
     * DEFAULT is neither of the two this setter reaches: with no call the table
     * renders screen-reader-only, so the numbers stay in the DOM (and stay the
     * surface assertions read) while the canvas is not followed by a disclosure
     * control most readers never open.
     *
     * `dataTable()` promotes it to the visible `<details>` ADR-0059 shipped as
     * the default. `dataTable(false)` removes it from the document altogether,
     * and the author then OWES the canvas an equivalent of its own; nothing here
     * can check that, which is why it is stated in the docs rather than guarded.
     *
     * Amends ADR-0059 D6 (2026-08-11). v5 has no equivalent at any version, so
     * there is no name to follow: the whole feature is an Oriel extension.
     *
     * The wire carries a STRING rather than a boolean because the state is
     * three-valued and Vue coerces an absent boolean prop to `false` rather than
     * `undefined` — the trap ADR-0027 and ADR-0032 both recorded — which would
     * silently collapse the default into the "removed" case.
     */
    public function dataTable(bool $visible = true): static
    {
        $this->dataTable = $visible;

        return $this;
    }

    /**
     * Chart.js options, merged over the renderer's own defaults client side.
     *
     * v5's equivalent accepts `RawJs`, an escape hatch that emits an
     * unescaped JavaScript expression into the page. That does not port and is
     * not wanted: this wire is JSON, and a prop that could carry executable
     * source would be a script-injection channel opened for configuration.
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

        $props['translations'] = $this->tableChrome();

        return $props + $this->pollProps();
    }

    /**
     * The data table's chrome (ADR-0061 Part 0b), server-resolved like every
     * other node's. Emitted UNCONDITIONALLY, which is ADR-0014's rule rather
     * than an oversight: a bag that appears only in some locales would make the
     * wire's SHAPE depend on the request's language. It rides even under
     * `dataTable(false)`, where nothing renders it, for the same reason.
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
     * The guard v5 does not have. A chart with nothing to plot, and a series
     * that does not line up with its own axis, are both authoring mistakes that
     * render as a plausible-looking picture of the wrong thing.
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

        foreach ($this->datasets as $dataset) {
            $data = $dataset['data'];

            if (! is_array($data) || $data === []) {
                throw new InvalidArgumentException(sprintf(
                    'The dataset "%s" on chart "%s" carries no data.',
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
