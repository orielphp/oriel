# Slider

A slider lets the reader drag one or more handles along a track to pick numbers. It is Filament v5's slider, setter for setter, and like Filament's it is drawn by [noUiSlider](https://refreshless.com/nouislider).

```php
use Oriel\Oriel\Schema\Components\Fields\Slider;

Slider::make('rating')
    ->label('Rating')
```

The first argument to `make()` is the field `name`, the single key that ties the value in form state, the rule key in your `FormRequest`, and the Inertia error bag entry together.

A slider can never be empty, because an empty slider has no handle to drag. So it is required from the start, as Filament's is, and a slider with no `default()` seeds its minimum. Either way the seed is moved to where the handle is actually drawn: inside any [range padding](#keeping-the-handles-off-the-ends), and onto a step. Call `required(false)` if your form wants otherwise.

## Installing noUiSlider

noUiSlider is an optional peer dependency of the renderer, so an application that renders no slider never installs it. One that does installs the version the renderer is built and tested against:

```bash
npm install nouislider@15.8.1
```

Render a slider without it and the console says what to install. Nothing else is imported. The renderer does not use noUiSlider's own stylesheet: the rules it needs ship inside `@oriel/vue3/oriel.css`, painted with your theme's tokens, so the slider follows your light and dark modes without a second stylesheet.

## The range and the step

The range is 0 to 100 unless you say otherwise, and the rules the field derives keep a submitted value inside it:

```php
use Oriel\Oriel\Schema\Components\Fields\Slider;

Slider::make('budget')
    ->range(minValue: 0, maxValue: 1000)
    ->step(50)
```

`minValue()` and `maxValue()` set one end each. With no step, any value between the ends can be chosen. With a step, the handle lands on the minimum plus a whole number of steps, and on the maximum itself when End is pressed. The rules follow that exactly: on a track of whole numbers whose steps count from zero, Filament's own pair agrees with the slider (`integer` for a step of 1 and `multiple_of` for any other), and the field derives that pair. Anywhere else they would refuse a value the slider produces, as `range(5, 95)->step(10)` produces 15, so the field derives a rule counting from the minimum instead.

The value is rounded to the step's decimal places before it is posted. noUiSlider reads a value back from a position along the track, so on a track the step does not divide, such as `range(0, 95)->step(10)`, it would otherwise hand over 20.000000000000004 for 20.

To allow any value and round what is chosen, give the number of decimal places instead:

```php
use Oriel\Oriel\Schema\Components\Fields\Slider;

Slider::make('distance')
    ->range(minValue: 0, maxValue: 20)
    ->decimalPlaces(1)
```

The renderer rounds what it sends, and the field derives `decimal:0,1`, so a value carrying more places than that is refused rather than stored unrounded. Filament rounds such a value on the server instead; Oriel has no step between your `FormRequest` and your save to do that in, so it says no.

### Keeping the handles off the ends

`rangePadding()` keeps every handle a distance from each end of the track, and the `min` and `max` rules move in with it:

```php
use Oriel\Oriel\Schema\Components\Fields\Slider;

Slider::make('distance')
    ->range(minValue: 0, maxValue: 20)
    ->rangePadding(1)
```

Pass two numbers to pad the start and the end differently, as `rangePadding([1, 3])`. With a step as well, noUiSlider rounds a padded end to its nearest step, even past the padding (a padding of 12 with a step of 10 lets the handle reach 10 and 90), and the rules move to where it lands rather than to the padding itself. Two tracks keep the `min` and `max` rules at the ends of the range instead: [unconstrained handles](#behaviour), which pad the first handle at the start and the last at the end only, and a padded [non-linear track](#a-non-linear-track), whose padding is rounded to a section's own step.

## Several handles

Give the slider a list as its default and it draws one handle per value, its value a list in the same order:

```php
use Oriel\Oriel\Schema\Components\Fields\Slider;

Slider::make('budget')
    ->range(minValue: 0, maxValue: 1000)
    ->default([200, 700])
```

Save it to a column cast to `array`. The default decides the slider's SHAPE, and nothing the reader posts can change it: the field derives `array`, `list` and `size:2` for the key and moves the value rules to `budget.*`, and filling the form, from a record or from a submitted body, takes only a value of that shape. Filament reads the shape off the submitted state, so a posted scalar would earn a range slider the rules of a single one; Oriel does not.

Each handle is named for assistive technology by the field's label and its position, as "Nightly budget, 1 of 2". Filament names every handle with the one label.

## A vertical track

```php
use Oriel\Oriel\Schema\Components\Fields\Slider;

Slider::make('temperature')
    ->range(minValue: 20, maxValue: 32)
    ->vertical()
```

A vertical track is 10rem tall and runs bottom to top, which noUiSlider calls right to left. Pass `rtl(false)` to run it top to bottom instead.

## Right to left

A horizontal track follows the page's own direction, so on a page with `dir="rtl"` it runs right to left without being told. `rtl()` forces it either way. Filament reads its panel's layout direction here; Oriel has no panel, and the page's direction is what your application already sets.

## Tooltips

```php
use Oriel\Oriel\Schema\Components\Fields\Slider;

Slider::make('budget')
    ->default([200, 700])
    ->tooltips([true, false])
```

`tooltips()` puts the value above every handle, or, given a list, above the handles whose entry is `true`. A tooltip shows the value rounded to `decimalPlaces()`. Filament also accepts a `RawJs` expression here to format it; see [what is refused](#what-is-refused).

## Filling the track

```php
use Oriel\Oriel\Schema\Components\Fields\Slider;

Slider::make('budget')
    ->default([200, 700])
    ->fillTrack([false, true, false])
```

The list has one entry per segment of the track, one more than the handles, so `[false, true, false]` fills the part between two handles. `fillTrack()` with no argument fills the part before a single handle.

## Pips

Pips are the marks along the track. `pips()` draws them across the range, and its mode chooses where the labelled ones fall:

```php
use Oriel\Oriel\Schema\Components\Fields\Slider;
use Oriel\Oriel\Schema\Components\Fields\Slider\Enums\PipsMode;

Slider::make('budget')
    ->range(minValue: 0, maxValue: 1000)
    ->pips(PipsMode::Values, density: 5)
    ->pipsValues([0, 250, 500, 750, 1000])
```

`PipsMode::Range` labels the two ends, `Steps` labels each step, `Positions` labels the percentages `pipsValues()` lists, `Count` labels as many evenly spaced points as it says, and `Values` labels the values it lists. The density is the spacing of the unlabelled marks, 10 unless you set it. `steppedPips()` rounds the labels to selectable values on a non-linear track. A pip label shows its value rounded to a whole number, as Filament's does without a formatter.

## The distance between handles

```php
use Oriel\Oriel\Schema\Components\Fields\Slider;

Slider::make('budget')
    ->default([200, 700])
    ->minDifference(100)
    ->maxDifference(800)
```

Both hold the handles apart, or together, while the reader drags. As Filament warns, neither is validated on the server: a hand-made request can post values closer or further apart. Say so in your `FormRequest` if it matters.

## Behaviour

```php
use Oriel\Oriel\Schema\Components\Fields\Slider;
use Oriel\Oriel\Schema\Components\Fields\Slider\Enums\Behavior;

Slider::make('budget')
    ->default([200, 700])
    ->fillTrack([false, true, false])
    ->behavior([Behavior::Tap, Behavior::Drag])
```

`Behavior::Tap`, the default, moves a handle to where the track is pressed. `Drag` lets the reader drag the filled segment to move two handles together, and `Fixed` beside it keeps their distance. `Unconstrained` lets handles pass each other, and cannot be combined with a minimum or maximum difference. `SmoothSteps` lets a handle glide while dragged and snap on release. `behavior(null)` switches every behaviour off, `Tap` included.

## A non-linear track

```php
use Oriel\Oriel\Schema\Components\Fields\Slider;

Slider::make('price')
    ->range(minValue: 0, maxValue: 10000)
    ->nonLinearPoints(['10%' => [500, 500], '50%' => [4000, 1000]])
```

Each key is a point along the track as a percentage, mapped to the value there, or to that value and the step until the next point. The per-section steps are not validated on the server, as Filament warns.

## Reacting to a change

A slider changes its value when a drag ends, on a tap and on a key press, and not at every step of a drag, so a `live()` slider sends one round trip per change. A `live(onBlur: true)` slider behaves the same way rather than waiting for focus to leave it, because a tap on the track moves the handle without focusing it, so no blur would ever follow. Filament does the same.

## Validation

A slider derives Filament's own rules for its key, and your `FormRequest` composes them through [`SchemaFormRequest`](07-validation.md#composing-rules-from-the-schema) or overrides any of them, as it does for every field:

- one handle: `required`, `numeric`, `min:` and `max:` where the handle can land, then the step rule (`integer` or `multiple_of:` on a track of whole numbers counted from zero, one counting from the minimum otherwise), then `decimal:0,n` for decimal places;
- several handles: `required`, `array`, `list` and `size:n` on the key, and `numeric`, the bounds, the step and the decimal places on each value;
- a [non-linear track](#a-non-linear-track) steps per section, which the server cannot know, so it derives no step rule, where Filament derives one for the whole track that refuses a section's own steps;
- then whatever you add with `rule()` or `nestedRecursiveRule()`, in the order you declared it.

A posted value reaches `validated()` as a number, one per handle, even when a hand-made request sends it as a string ([Numbers arrive as numbers](07-validation.md#numbers-arrive-as-numbers)).

## Accessibility

Each handle is a `slider`: it is reached with Tab, moved with the arrow keys, by a larger step with Page Up and Page Down, and to either end with Home and End, and a vertical or right to left track turns the arrows with it. It is named by the field's label, and by its position too when there are several. The helper text and any error describe it, and a refused value marks it invalid. A disabled slider leaves the tab order and says it is disabled. A finger on the track moves the handle rather than scrolling the page.

## What is refused

Three of Filament's setters take a `RawJs` expression, JavaScript written in PHP and run in the browser: a tooltip formatter, `pipsFormatter()` and `pipsFilter()`. Oriel's wire carries data and never code, for the reason [charts](../20-widgets.md) refuse `RawJs` options, so `pipsFormatter()` and `pipsFilter()` throw with that reason, and `tooltips()` takes only booleans.

A combination noUiSlider would refuse in the browser, leaving an empty space where the slider should be, is refused while the form builds instead, with a message naming the field: a range with no room, a step that is not above zero, a `fillTrack()` or `tooltips()` list of the wrong length, `Behavior::Fixed` without exactly two handles, a maximum difference on one handle, unconstrained handles held apart, a padding wider than the range, and pip values that do not suit the mode.

Related pages: [Forms getting started](01-getting-started.md), [Validation](07-validation.md), [Reactivity](16-reactivity.md).

Design rationale: [ADR-0105 The slider](../adr/0105-the-slider.md).
