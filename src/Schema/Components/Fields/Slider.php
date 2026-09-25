<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Closure;
use InvalidArgumentException;
use LogicException;
use Oriel\Oriel\Schema\Components\Fields\Slider\Enums\Behavior;
use Oriel\Oriel\Schema\Components\Fields\Slider\Enums\PipsMode;
use Oriel\Oriel\Schema\Components\Fields\Slider\Rules\OnTheTrack;

/**
 * A slider (ADR-0105): one or more handles dragged along a track to pick
 * numbers, v5's `Filament\Forms\Components\Slider` with its 21 author setters
 * (v5.8.4 `168ecae`, `packages/forms/src/Components/Slider.php`).
 *
 * v5 hands every option to noUiSlider, and so does Oriel: the renderer wraps
 * noUiSlider behind one adapter (the fifth standing-rule-2 exception, after
 * EasyMDE, Tiptap, chart.js and vue-currency-input). The wire carries the options as data, never as code:
 * v5's three `RawJs` formatters (`tooltips(RawJs)`, `pipsFormatter()` and
 * `pipsFilter()`) are refused on the ground ADR-0059 refused `Chart::options()`
 * as `RawJs`, because a prop that can carry executable source is a script
 * injection channel.
 *
 * The state is a number, or a list of numbers for a slider with several
 * handles, which v5 decides from the state's shape (`isMultiple()`) and Oriel
 * decides from the default the author declares, whose shape no fill changes.
 */
final class Slider extends Field
{
    /** @var Behavior|list<Behavior>|Closure|null */
    private Behavior|array|Closure|null $behavior = Behavior::Tap;

    /** @var bool|list<bool>|Closure */
    private bool|array|Closure $tooltips = false;

    private PipsMode|Closure|null $pipsMode = null;

    /**
     * v5's `setUp()` marks a slider required: it can never be empty, because an
     * empty slider has no handle to drag. An author may still say otherwise.
     */
    protected function configure(): void
    {
        $this->required();

        parent::configure();
    }

    /**
     * The initial value: a number, or a list of numbers for one handle each.
     * Unset, the renderer seeds the smallest value the reader can select, which
     * is the minimum moved in by the range padding (ADR-0105 D4).
     *
     * @param  int|float|list<int|float>|Closure  $default
     */
    public function default(int|float|array|Closure $default): static
    {
        if (is_array($default)) {
            self::assertValues($default);
        }

        return $this->prop('default', $default);
    }

    /**
     * ADR-0029 fill. A decimal column reads back as a numeric string and an
     * array cast as a list of them, so both are taken as numbers. Only a value
     * of the declared shape is taken, one number or one per declared handle;
     * anything else is left to the default, per the fill tolerance contract,
     * and a posted one is left to the rules that shape derives.
     *
     * This is the one guard on the slider's shape. A composed request pushes
     * the posted body through here before it reads the rules, so a fill that
     * took any shape would let a posted scalar earn a range slider scalar rules
     * and a posted third value earn `size:3` (ADR-0105 D5).
     */
    protected function fillDefault(mixed $value): void
    {
        if (! $this->isMultiple()) {
            if (is_numeric($value)) {
                $this->prop('default', +$value);
            }

            return;
        }

        if (is_array($value) && array_is_list($value) && count($value) === $this->handleCount() && array_filter($value, is_numeric(...)) === $value) {
            $this->prop('default', array_map(static fn (mixed $number): int|float => +$number, $value));
        }
    }

    public function range(int|float|Closure $minValue, int|float|Closure $maxValue): static
    {
        return $this->minValue($minValue)->maxValue($maxValue);
    }

    public function minValue(int|float|Closure $minValue): static
    {
        return $this->propUnlessResolved('minValue', $minValue, 0);
    }

    public function maxValue(int|float|Closure $maxValue): static
    {
        return $this->propUnlessResolved('maxValue', $maxValue, 100);
    }

    public function step(int|float|Closure|null $step): static
    {
        return $this->propUnlessResolved('step', $step, null);
    }

    public function decimalPlaces(int|Closure|null $decimalPlaces): static
    {
        return $this->propUnlessResolved('decimalPlaces', $decimalPlaces, null);
    }

    /**
     * @param  int|array{0: int, 1: int}|Closure|null  $padding
     */
    public function rangePadding(int|array|Closure|null $padding = null): static
    {
        return $this->propUnlessResolved('rangePadding', $padding, null);
    }

    /**
     * @param  list<bool>|Closure|null  $fill  one entry per segment of the track, so one more than the handles
     */
    public function fillTrack(array|Closure|null $fill = [true, false]): static
    {
        return $this->propUnlessResolved('fillTrack', $fill, null);
    }

    public function vertical(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('vertical', $condition, false);
    }

    /**
     * Unset, the track follows the page's own direction, and a vertical one runs
     * bottom to top, which noUiSlider calls right-to-left: v5's default, with
     * the page's `dir` where v5 reads its panel's layout direction. So `false`
     * is a real value here, and is what makes a vertical track run top to bottom.
     */
    public function rtl(bool|Closure|null $condition = true): static
    {
        return $this->propUnlessResolved('rtl', $condition, null);
    }

    /**
     * @param  Behavior|list<Behavior>|Closure|null  $behavior  null switches every behavior off, Tap included
     */
    public function behavior(Behavior|array|Closure|null $behavior = null): static
    {
        $this->behavior = $behavior;

        return $this;
    }

    /**
     * One tooltip on every handle, or a list with one entry per handle. v5 also
     * takes a `RawJs` formatter here, which is refused (see the class docblock):
     * a tooltip shows the value rounded to `decimalPlaces()`, as v5's does
     * without one.
     *
     * @param  bool|list<bool>|Closure  $tooltips
     */
    public function tooltips(bool|array|Closure $tooltips = true): static
    {
        if (is_array($tooltips)) {
            self::assertTooltips($tooltips);
        }

        $this->tooltips = $tooltips;

        return $this;
    }

    public function pips(PipsMode|Closure|null $mode = PipsMode::Range, int|Closure|null $density = null): static
    {
        return $this->pipsMode($mode)->pipsDensity($density);
    }

    public function pipsMode(PipsMode|Closure|null $mode): static
    {
        $this->pipsMode = $mode;

        return $this;
    }

    public function pipsDensity(int|Closure|null $density): static
    {
        return $this->propUnlessResolved('pipsDensity', $density, null);
    }

    /**
     * @param  int|float|list<int|float>|Closure|null  $values
     */
    public function pipsValues(int|float|array|Closure|null $values): static
    {
        return $this->propUnlessResolved('pipsValues', $values, null);
    }

    public function steppedPips(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('steppedPips', $condition, false);
    }

    /** Refused: v5's formatter is a `RawJs` expression, and the wire carries no code (ADR-0105 D2). */
    public function pipsFormatter(mixed $formatter): never
    {
        throw new LogicException('Slider::pipsFormatter() is refused: v5 takes a RawJs expression there, and a prop that can carry executable source is a script injection channel (ADR-0059, ADR-0105). Pip labels show the value rounded to a whole number, as v5\'s do without a formatter.');
    }

    /** Refused: v5's filter is a `RawJs` expression, and the wire carries no code (ADR-0105 D2). */
    public function pipsFilter(mixed $filter): never
    {
        throw new LogicException('Slider::pipsFilter() is refused: v5 takes a RawJs expression there, and a prop that can carry executable source is a script injection channel (ADR-0059, ADR-0105). Choose where pips fall with pips(), pipsDensity() and pipsValues().');
    }

    /**
     * Points along the track, as a percentage of its length, mapped to the value
     * there, or to that value and the step until the next point.
     *
     * @param  array<string, int|float|array{0: int|float, 1: int|float}>|Closure|null  $points
     */
    public function nonLinearPoints(array|Closure|null $points): static
    {
        return $this->propUnlessResolved('nonLinearPoints', $points, null);
    }

    public function minDifference(int|Closure|null $minDifference = null): static
    {
        return $this->propUnlessResolved('minDifference', $minDifference, null);
    }

    public function maxDifference(int|Closure|null $difference = null): static
    {
        return $this->propUnlessResolved('maxDifference', $difference, null);
    }

    public function getMinValue(): int|float
    {
        $value = $this->resolve('minValue');

        return is_int($value) || is_float($value) ? $value : 0;
    }

    public function getMaxValue(): int|float
    {
        $value = $this->resolve('maxValue');

        return is_int($value) || is_float($value) ? $value : 100;
    }

    /** The smallest value the reader can select: v5's `getMinValueWithPadding()`. */
    public function getMinValueWithPadding(): int|float
    {
        return $this->getMinValue() + $this->padding()[0];
    }

    /** The largest value the reader can select: v5's `getMaxValueWithPadding()`. */
    public function getMaxValueWithPadding(): int|float
    {
        return $this->getMaxValue() - $this->padding()[1];
    }

    /**
     * Whether the slider has one handle per value of a list: v5's `isMultiple()`,
     * read off the seeded default, whose shape only the author sets (a fill
     * keeps it; see fillDefault()).
     */
    public function isMultiple(): bool
    {
        return is_array($this->resolve('default'));
    }

    /**
     * v5's `setUp()` rules for one value, in its order: `numeric`, the padded
     * `min:` and `max:`, then `integer` for a step of exactly 1 and
     * `multiple_of:` for any other. A slider of several handles derives the
     * list's shape here and moves these to `{name}.*`, as v5 does with
     * `nestedRecursiveRule()`.
     *
     * @return list<mixed>
     */
    protected function derivedShapeRules(): array
    {
        if (! $this->isMultiple()) {
            return $this->valueRules();
        }

        // DIVERGENCE (ADR-0105 D5): v5 validates each value and not the count, so
        // a forged list of any length reached the record. A slider draws exactly
        // one handle per seeded value.
        return ['array', 'list', 'size:'.$this->handleCount()];
    }

    /** @return list<mixed> */
    public function getNestedRecursiveValidationRules(): array
    {
        $rules = parent::getNestedRecursiveValidationRules();

        return $this->isMultiple() ? [...$this->valueRules(), ...$rules] : $rules;
    }

    protected function type(): string
    {
        return 'slider';
    }

    /**
     * @return array<string, mixed>
     */
    protected function resolveProps(): array
    {
        $props = parent::resolveProps();
        $handles = $this->handleCount();

        $step = $this->resolve('step');

        if ((is_int($step) || is_float($step)) && $step <= 0) {
            throw new InvalidArgumentException(sprintf('Slider "%s" needs a step above zero, got %s.', $this->named(), $step));
        }

        if ($this->getMinValue() >= $this->getMaxValue()) {
            throw new InvalidArgumentException(sprintf('Slider "%s" needs a minValue below its maxValue, got %s and %s.', $this->named(), $this->getMinValue(), $this->getMaxValue()));
        }

        $behavior = $this->behaviorForWire($handles);

        if ($behavior !== 'tap') {
            $props['behavior'] = $behavior;
        }

        $tooltips = $this->resolveTooltips($handles);

        if ($tooltips !== false) {
            $props['tooltips'] = $tooltips;
        }

        $props = $this->resolvePips($props);

        $this->assertTrackFill($props['fillTrack'] ?? null, $handles);
        $this->assertPadding();
        $this->assertDifferences($props, $handles, $behavior);

        if (isset($props['nonLinearPoints'])) {
            self::assertNonLinearPoints($props['nonLinearPoints']);
        }

        // ADR-0105 D3: an accessible name per handle, which v5 does not give. The
        // renderer fills the position in, since it draws the handles.
        if ($handles > 1) {
            $props['translations'] = ['handle' => $this->chrome('forms.slider_handle')];
        }

        return $props;
    }

    private function resolve(string $prop): mixed
    {
        return $this->evaluate($this->propValue($prop), $this->evaluationBag());
    }

    /**
     * v5's rules for one value, bounded and stepped where noUiSlider actually
     * lands (ADR-0105 D5, measured against 15.8.1). It clamps a value to the
     * padding, then rounds it to the NEAREST step counted from the minimum,
     * ties up, and reaches the maximum exactly only with no end padding
     * (`nouislider.ts` `checkHandlePosition()` and `getStep()`). v5 counts its
     * `multiple_of` from zero and bounds at the padding itself, so it refused
     * values its own slider produced; its rules are kept wherever they agree.
     *
     * @return list<mixed>
     */
    private function valueRules(): array
    {
        [$low, $high, $endpoint] = $this->landing();
        $rules = ['numeric', 'min:'.self::number($low), 'max:'.self::number($high)];
        $step = $this->resolve('step');
        $min = $this->getMinValue();
        $max = $this->getMaxValue();

        // A non-linear track steps per section, which the server cannot know
        // (v5 says as much), so it derives no step rule at all.
        if ((is_int($step) || is_float($step)) && $this->resolve('nonLinearPoints') === null) {
            [$start, $end] = $this->padding();

            // v5's own rule where it says the same thing exactly, which takes a
            // track of whole numbers whose steps count from zero; noUiSlider's
            // percentages carry float noise on any other.
            $whole = is_int($min) && is_int($max) && is_int($step) && is_int($start) && is_int($end);
            $fromZero = $whole && $min % $step === 0 && (! $endpoint || ($max - $min) % $step === 0);

            $rules[] = match (true) {
                $fromZero && $step === 1 => 'integer',
                $fromZero => 'multiple_of:'.$step,
                default => new OnTheTrack($min, $step, $endpoint ? $max : null),
            };
        }

        // DIVERGENCE (ADR-0105 D5): v5 rounds a submitted value in its state cast.
        // Oriel has no step between validation and the application's save, so a
        // value carrying more places than the field rounds to is refused rather
        // than stored unrounded.
        $places = $this->resolve('decimalPlaces');

        if (is_int($places)) {
            $rules[] = 'decimal:0,'.$places;
        }

        return $rules;
    }

    /**
     * The lowest and highest values noUiSlider can land on, and whether the
     * maximum itself is one, computed in PERCENT of the track as 15.8.1 computes
     * them: a padding becomes `getAbsoluteDistance()` of `getDistance()`, the
     * step `handleStepPoint()`'s percentage, and a value `getStep()` then
     * `limit()` then `fromStepping()`. Mirrored operation for operation because a
     * tie at a padded end rounds by the float noise of exactly that arithmetic,
     * which value units round differently (the review's second pass, F1).
     *
     * An unconstrained range pads its first handle at the start and its last at
     * the end only, so any handle may reach either end; a non-linear track
     * rounds a padding to its section's step, which is not mirrored, so both are
     * bounded at the track's own ends.
     *
     * @return array{0: int|float, 1: int|float, 2: bool}
     */
    private function landing(): array
    {
        $min = $this->getMinValue();
        $max = $this->getMaxValue();
        [$start, $end] = $this->padding();
        $step = $this->resolve('step');

        if ($this->resolve('nonLinearPoints') !== null || ($this->isMultiple() && $this->isUnconstrained())) {
            return [$min, $max, true];
        }

        if ((! is_int($step) && ! is_float($step)) || $step <= 0) {
            return [$min + $start, $max - $end, $end == 0];
        }

        $range = $max - $min;
        $stepPct = ($step * 100) / $range;
        $lowPct = $start == 0 ? 0 : ((($start * 100) / $range) * 100) / 100;
        $highPct = $end == 0 ? 100 : 100 - ((($end * 100) / $range) * 100) / 100;
        $high = self::fromStepping(self::snap($highPct, $stepPct), $min, $max);

        return [self::fromStepping(self::snap($lowPct, $stepPct), $min, $max), $high, $high == $max];
    }

    /** noUiSlider's `getStep()` on a linear track, then `limit()`. */
    private static function snap(float|int $pct, float|int $stepPct): float|int
    {
        if ($pct == 100) {
            return 100;
        }

        $steps = $pct / $stepPct;
        $floor = floor($steps);

        // JavaScript's Math.round: half up.
        $rounded = ($steps - $floor >= 0.5 ? $floor + 1 : $floor) * $stepPct;

        return max(0, min(100, $rounded));
    }

    /** noUiSlider's `fromStepping()` on a linear track. */
    private static function fromStepping(float|int $pct, int|float $min, int|float $max): int|float
    {
        return $pct >= 100 ? $max : ($pct * ($max - $min)) / 100 + $min;
    }

    private function isUnconstrained(): bool
    {
        $behavior = $this->evaluate($this->behavior, $this->evaluationBag());

        return in_array(Behavior::Unconstrained, $behavior instanceof Behavior ? [$behavior] : (is_array($behavior) ? $behavior : []), true);
    }

    /**
     * A bound as a rule reads it, without float noise (`0.30000000000000004`),
     * to fifteen significant digits, which is every digit a double holds
     * exactly: twelve cut a 13-digit maximum short (the review's second pass, F7).
     */
    private static function number(int|float $value): string
    {
        return (string) (float) sprintf('%.15g', $value);
    }

    private function handleCount(): int
    {
        $default = $this->resolve('default');

        return is_array($default) ? count($default) : 1;
    }

    /** @return array{0: int|float, 1: int|float} */
    private function padding(): array
    {
        $padding = $this->resolve('rangePadding');

        if (is_int($padding) || is_float($padding)) {
            return [$padding, $padding];
        }

        if (is_array($padding) && count($padding) === 2 && is_numeric($padding[0] ?? null) && is_numeric($padding[1] ?? null)) {
            return [+$padding[0], +$padding[1]];
        }

        return [0, 0];
    }

    private function named(): string
    {
        return $this->fieldName() ?? '?';
    }

    /**
     * v5's `getBehaviorForJs()`: the keywords joined, or `none` for none at all.
     */
    private function behaviorForWire(int $handles): string
    {
        $resolved = $this->evaluate($this->behavior, $this->evaluationBag());
        $behaviors = $resolved instanceof Behavior ? [$resolved] : (is_array($resolved) ? $resolved : []);

        foreach ($behaviors as $behavior) {
            if (! $behavior instanceof Behavior) {
                throw new InvalidArgumentException(sprintf('Slider "%s" takes behavior() as Behavior cases.', $this->named()));
            }
        }

        if (in_array(Behavior::Fixed, $behaviors, true) && $handles !== 2) {
            throw new InvalidArgumentException(sprintf('Slider "%s" uses Behavior::Fixed, which noUiSlider allows only with two handles; it has %d.', $this->named(), $handles));
        }

        if ($behaviors === []) {
            return 'none';
        }

        return implode('-', array_map(static fn (Behavior $behavior): string => $behavior->value, $behaviors));
    }

    /** @return bool|list<bool> */
    private function resolveTooltips(int $handles): bool|array
    {
        $tooltips = $this->evaluate($this->tooltips, $this->evaluationBag());

        if (is_bool($tooltips)) {
            return $tooltips;
        }

        if (! is_array($tooltips) || ! array_is_list($tooltips)) {
            throw new InvalidArgumentException(sprintf('Slider "%s" takes tooltips() as a boolean or a list of booleans.', $this->named()));
        }

        self::assertTooltips($tooltips);

        if (count($tooltips) !== $handles) {
            throw new InvalidArgumentException(sprintf('Slider "%s" lists %d tooltips for %d handles; noUiSlider needs one entry per handle.', $this->named(), count($tooltips), $handles));
        }

        return in_array(true, $tooltips, true) ? $tooltips : false;
    }

    /**
     * v5 sends noUiSlider its pips only when a mode is set, so the density,
     * values and stepping of a slider with no mode are inert and do not travel.
     *
     * @param  array<string, mixed>  $props
     * @return array<string, mixed>
     */
    private function resolvePips(array $props): array
    {
        $mode = $this->evaluate($this->pipsMode, $this->evaluationBag());

        if (! $mode instanceof PipsMode) {
            unset($props['pipsDensity'], $props['pipsValues'], $props['steppedPips']);

            return $props;
        }

        $values = $props['pipsValues'] ?? null;

        $valid = match ($mode) {
            PipsMode::Count => is_int($values) && $values >= 2,
            PipsMode::Positions, PipsMode::Values => is_array($values) && $values !== [] && array_filter($values, is_numeric(...)) === $values,
            PipsMode::Range, PipsMode::Steps => true,
        };

        if (! $valid) {
            throw new InvalidArgumentException(sprintf(
                'Slider "%s" draws its pips by %s, which needs pipsValues() to be %s.',
                $this->named(),
                $mode->name,
                $mode === PipsMode::Count ? 'a count of at least 2' : 'a list of numbers',
            ));
        }

        return [...$props, 'pipsMode' => $mode->value];
    }

    private function assertTrackFill(mixed $fill, int $handles): void
    {
        if ($fill === null) {
            return;
        }

        if (! is_array($fill) || ! array_is_list($fill) || array_filter($fill, is_bool(...)) !== $fill || count($fill) !== $handles + 1) {
            throw new InvalidArgumentException(sprintf('Slider "%s" needs fillTrack() to list one boolean per segment of the track: %d for %d handles.', $this->named(), $handles + 1, $handles));
        }
    }

    private function assertPadding(): void
    {
        $padding = $this->resolve('rangePadding');

        if ($padding === null) {
            return;
        }

        [$start, $end] = $this->padding();
        $shaped = is_int($padding) || is_float($padding) || (is_array($padding) && count($padding) === 2 && array_is_list($padding));

        if (! $shaped || $start < 0 || $end < 0 || $start + $end > $this->getMaxValue() - $this->getMinValue()) {
            throw new InvalidArgumentException(sprintf('Slider "%s" needs rangePadding() to be one or two non-negative numbers that together fit inside its range.', $this->named()));
        }
    }

    /**
     * @param  array<string, mixed>  $props
     */
    private function assertDifferences(array $props, int $handles, string $behavior): void
    {
        $hasMin = isset($props['minDifference']);
        $hasMax = isset($props['maxDifference']);

        if ($hasMax && $handles < 2) {
            throw new InvalidArgumentException(sprintf('Slider "%s" sets maxDifference(), which noUiSlider supports only with two or more handles.', $this->named()));
        }

        if (($hasMin || $hasMax) && str_contains($behavior, Behavior::Unconstrained->value)) {
            throw new InvalidArgumentException(sprintf('Slider "%s" combines Behavior::Unconstrained with a minimum or maximum difference, which noUiSlider refuses: unconstrained handles may pass each other.', $this->named()));
        }
    }

    /**
     * @param  array<mixed>  $values
     */
    private static function assertValues(array $values): void
    {
        if ($values === [] || ! array_is_list($values) || array_filter($values, static fn (mixed $value): bool => is_int($value) || is_float($value)) !== $values) {
            throw new InvalidArgumentException('A slider\'s default is a number, or a non-empty list of numbers with one per handle.');
        }
    }

    /**
     * @param  array<mixed>  $tooltips
     */
    private static function assertTooltips(array $tooltips): void
    {
        if (array_filter($tooltips, is_bool(...)) !== $tooltips) {
            throw new InvalidArgumentException('Slider::tooltips() takes booleans, one per handle. v5 also accepts a RawJs formatter there, which is refused: a prop that can carry executable source is a script injection channel (ADR-0059, ADR-0105).');
        }
    }

    private static function assertNonLinearPoints(mixed $points): void
    {
        $valid = is_array($points) && $points !== [];

        foreach (is_array($points) ? $points : [] as $key => $value) {
            $percent = is_string($key) && preg_match('/^(\d+(?:\.\d+)?)%$/', $key, $match) === 1 ? (float) $match[1] : null;
            $pair = is_array($value) && array_is_list($value) && count($value) === 2 && is_numeric($value[0]) && is_numeric($value[1]);

            if ($percent === null || $percent <= 0 || $percent >= 100 || (! is_numeric($value) && ! $pair)) {
                $valid = false;
            }
        }

        if (! $valid) {
            throw new InvalidArgumentException('Slider::nonLinearPoints() takes percentages strictly between 0% and 100%, such as \'20%\', each mapped to a value or to a value and the step until the next point.');
        }
    }
}
