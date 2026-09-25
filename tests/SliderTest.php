<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Oriel\Oriel\Schema\Components\Fields\Slider;
use Oriel\Oriel\Schema\Components\Fields\Slider\Enums\Behavior;
use Oriel\Oriel\Schema\Components\Fields\Slider\Enums\PipsMode;
use Oriel\Oriel\Schema\Components\Fields\Slider\Rules\OnTheTrack;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Envelope;

/**
 * ADR-0105: v5's slider, its 21 setters on the wire as data, the RawJs refusals,
 * the per-handle names v5 does not give, and the rules it derives.
 */
function sliderProps(Slider $field): array
{
    return Envelope::make($field)->toArray()['schema']['props'];
}

/** @return array<string, mixed> */
function sliderRules(Slider $field): array
{
    return Form::make('/prices')->schema([$field])->getValidationRules(Request::create('/prices', 'POST'));
}

// ---------------------------------------------------------------------------
// The wire
// ---------------------------------------------------------------------------

it('serializes as a slider carrying only what was asked for, and required as v5 makes it', function (): void {
    expect(sliderProps(Slider::make('rating')->label('Rating')))->toEqual([
        'name' => 'rating',
        'label' => 'Rating',
        'required' => true,
    ]);
});

it('lets an author say a slider is not required', function (): void {
    expect(sliderProps(Slider::make('rating')->required(false)))->not->toHaveKey('required');
});

it('carries every option v5 hands noUiSlider, each under its setter\'s name', function (): void {
    $props = sliderProps(Slider::make('price')
        ->range(10, 90)
        ->step(5)
        ->decimalPlaces(1)
        ->rangePadding([5, 10])
        ->fillTrack([false, true, false])
        ->vertical()
        ->rtl(false)
        ->behavior([Behavior::Tap, Behavior::Drag, Behavior::SmoothSteps])
        ->tooltips([true, false])
        ->pips(PipsMode::Positions, density: 4)
        ->pipsValues([0, 50, 100])
        ->steppedPips()
        ->nonLinearPoints(['20%' => 30, '50%' => [60, 1]])
        ->minDifference(10)
        ->default([20, 70]));

    expect($props)->toMatchArray([
        'minValue' => 10,
        'maxValue' => 90,
        'step' => 5,
        'decimalPlaces' => 1,
        'rangePadding' => [5, 10],
        'fillTrack' => [false, true, false],
        'vertical' => true,
        'rtl' => false,
        'behavior' => 'tap-drag-smooth-steps',
        'tooltips' => [true, false],
        'pipsMode' => 'positions',
        'pipsDensity' => 4,
        'pipsValues' => [0, 50, 100],
        'steppedPips' => true,
        'nonLinearPoints' => ['20%' => 30, '50%' => [60, 1]],
        'minDifference' => 10,
        'default' => [20, 70],
        'translations' => ['handle' => ':position of :count'],
    ]);
});

it('resolves every option from a closure', function (): void {
    $props = sliderProps(Slider::make('price')
        ->minValue(fn (): int => 1)
        ->maxValue(fn (): int => 9)
        ->step(fn (): int => 2)
        ->vertical(fn (): bool => true)
        ->rtl(fn (): bool => true)
        ->behavior(fn (): Behavior => Behavior::Drag)
        ->tooltips(fn (): bool => true)
        ->pips(fn (): PipsMode => PipsMode::Steps)
        ->default(fn (): int => 3));

    expect($props)->toMatchArray([
        'minValue' => 1, 'maxValue' => 9, 'step' => 2, 'vertical' => true, 'rtl' => true,
        'behavior' => 'drag', 'tooltips' => true, 'pipsMode' => 'steps', 'default' => 3,
    ]);
});

it('omits each option at its v5 default, including a closure that resolves to it', function (): void {
    $props = sliderProps(Slider::make('price')
        ->minValue(fn (): int => 0)
        ->maxValue(100)
        ->vertical(fn (): bool => false)
        ->behavior(Behavior::Tap)
        ->tooltips([false])
        ->steppedPips(false));

    expect($props)->toEqual(['name' => 'price', 'required' => true]);
});

it('keeps rtl a three-way value, since false is what runs a vertical track top to bottom', function (): void {
    expect(sliderProps(Slider::make('a')->rtl()))->toHaveKey('rtl', true)
        ->and(sliderProps(Slider::make('a')->rtl(false)))->toHaveKey('rtl', false)
        ->and(sliderProps(Slider::make('a')))->not->toHaveKey('rtl')
        ->and(sliderProps(Slider::make('a')->rtl(null)))->not->toHaveKey('rtl');
});

it('switches every behavior off, Tap included, with behavior(null)', function (): void {
    expect(sliderProps(Slider::make('a')->behavior(null))['behavior'])->toBe('none')
        ->and(sliderProps(Slider::make('a')->behavior([]))['behavior'])->toBe('none');
});

// v5 sends its pips object only when a mode is set (slider.js:47-56), so the
// rest of the family is inert without one and does not travel.
it('drops the pip density, values and stepping when no pip mode is set, and carries them with one', function (): void {
    $inert = sliderProps(Slider::make('a')->pipsDensity(5)->pipsValues(4)->steppedPips());
    $live = sliderProps(Slider::make('a')->pips(PipsMode::Count, 5)->pipsValues(4)->steppedPips());

    expect($inert)->not->toHaveKeys(['pipsMode', 'pipsDensity', 'pipsValues', 'steppedPips'])
        ->and($live)->toMatchArray(['pipsMode' => 'count', 'pipsDensity' => 5, 'pipsValues' => 4, 'steppedPips' => true]);
});

it('names a handle only on a slider with several, since one handle is the field', function (): void {
    expect(sliderProps(Slider::make('a')->default(40)))->not->toHaveKey('translations')
        ->and(sliderProps(Slider::make('a')->default([20, 40, 60]))['translations'])->toBe(['handle' => ':position of :count']);
});

// ---------------------------------------------------------------------------
// The refusals: code on the wire, and what noUiSlider would throw in the browser
// ---------------------------------------------------------------------------

it('refuses v5\'s two RawJs pip setters by name', function (string $method): void {
    expect(fn () => Slider::make('a')->{$method}('$value'))->toThrow(LogicException::class, "Slider::{$method}() is refused: v5 takes a RawJs expression there");
})->with(['pipsFormatter', 'pipsFilter']);

it('refuses anything but a boolean where v5 also takes a RawJs tooltip formatter', function (): void {
    expect(fn () => Slider::make('a')->tooltips([true, '`$${$value}`']))->toThrow(InvalidArgumentException::class, 'which is refused: a prop that can carry executable source')
        ->and(fn () => sliderProps(Slider::make('a')->default([1, 2])->tooltips(fn (): array => [true, 'x'])))->toThrow(InvalidArgumentException::class, 'which is refused');
});

it('refuses, at build, each option noUiSlider would throw on in the browser', function (Closure $build, string $message): void {
    expect(fn () => sliderProps($build()))->toThrow(InvalidArgumentException::class, $message);
})->with([
    'a range with no room' => [fn () => Slider::make('a')->range(50, 50), 'needs a minValue below its maxValue'],
    'a fill that miscounts the segments' => [fn () => Slider::make('a')->default([10, 20])->fillTrack([true, false]), 'one boolean per segment of the track: 3 for 2 handles'],
    'tooltips that miscount the handles' => [fn () => Slider::make('a')->default([10, 20])->tooltips([true]), 'lists 1 tooltips for 2 handles'],
    'a fixed pair of one handle' => [fn () => Slider::make('a')->behavior([Behavior::Drag, Behavior::Fixed]), 'Behavior::Fixed, which noUiSlider allows only with two handles'],
    'a maximum difference on one handle' => [fn () => Slider::make('a')->maxDifference(10), 'supports only with two or more handles'],
    'unconstrained handles held apart' => [fn () => Slider::make('a')->default([10, 20])->minDifference(5)->behavior(Behavior::Unconstrained), 'combines Behavior::Unconstrained with a minimum or maximum difference'],
    'a negative padding' => [fn () => Slider::make('a')->rangePadding(-1), 'one or two non-negative numbers'],
    'a padding wider than the range' => [fn () => Slider::make('a')->range(0, 10)->rangePadding([6, 6]), 'together fit inside its range'],
    'a padding of three numbers' => [fn () => Slider::make('a')->rangePadding([1, 2, 3]), 'one or two non-negative numbers'],
    'a count of pips below two' => [fn () => Slider::make('a')->pips(PipsMode::Count)->pipsValues(1), 'needs pipsValues() to be a count of at least 2'],
    'positions with no list' => [fn () => Slider::make('a')->pips(PipsMode::Positions), 'needs pipsValues() to be a list of numbers'],
    'a non-linear point at the end' => [fn () => Slider::make('a')->nonLinearPoints(['100%' => 50]), 'strictly between 0% and 100%'],
    'a non-linear point with no percent' => [fn () => Slider::make('a')->nonLinearPoints(['20' => 50]), 'strictly between 0% and 100%'],
    'a non-linear point of three numbers' => [fn () => Slider::make('a')->nonLinearPoints(['20%' => [1, 2, 3]]), 'strictly between 0% and 100%'],
]);

it('refuses a default that is not a number or a list of them', function (): void {
    expect(fn () => Slider::make('a')->default([]))->toThrow(InvalidArgumentException::class, 'a non-empty list of numbers')
        ->and(fn () => Slider::make('a')->default([1, '2']))->toThrow(InvalidArgumentException::class, 'a non-empty list of numbers')
        ->and(fn () => Slider::make('a')->default(['low' => 1]))->toThrow(InvalidArgumentException::class, 'a non-empty list of numbers');
});

// ---------------------------------------------------------------------------
// Fill
// ---------------------------------------------------------------------------

it('fills from a record, taking a decimal column and an array cast as numbers', function (): void {
    $form = Form::make('/prices')->schema([Slider::make('one'), Slider::make('pair')->default([0, 100]), Slider::make('kept')->default(5)])
        ->fill(['one' => '12.5', 'pair' => ['20', 70], 'kept' => 'not a number']);
    $children = Envelope::make($form)->toArray()['schema']['children'];

    expect($children[0]['props']['default'])->toBe(12.5)
        ->and($children[1]['props']['default'])->toBe([20, 70])
        ->and($children[2]['props']['default'])->toBe(5);
});

// ---------------------------------------------------------------------------
// The rules (ADR-0073 composition of v5's setUp())
// ---------------------------------------------------------------------------

it('derives v5\'s rules for one handle, the bounds moved in by the padding', function (): void {
    expect(sliderRules(Slider::make('price')))->toBe(['price' => ['required', 'numeric', 'min:0', 'max:100']])
        ->and(sliderRules(Slider::make('price')->range(10, 90)->rangePadding([5, 10])))->toBe(['price' => ['required', 'numeric', 'min:15', 'max:80']]);
});

it('derives integer for a step of exactly 1 and multiple_of for any other, as v5 does', function (): void {
    expect(sliderRules(Slider::make('a')->step(1))['a'])->toContain('integer')->not->toContain('multiple_of:1')
        ->and(sliderRules(Slider::make('a')->step(5))['a'])->toContain('multiple_of:5')->not->toContain('integer')
        // A step that is not a whole number takes the rule counting from the
        // minimum: noUiSlider's percentages carry float noise v5's string misreads.
        ->and(sliderRules(Slider::make('a')->step(0.5))['a'][4])->toBeInstanceOf(OnTheTrack::class);
});

it('refuses a value carrying more places than decimalPlaces() rounds to', function (): void {
    expect(sliderRules(Slider::make('a')->decimalPlaces(2))['a'])->toBe(['required', 'numeric', 'min:0', 'max:100', 'decimal:0,2']);
});

it('derives a list of exactly one value per handle, and moves the value rules to each', function (): void {
    expect(sliderRules(Slider::make('price')->default([20, 70])->step(5)))->toBe([
        'price' => ['required', 'array', 'list', 'size:2'],
        'price.*' => ['numeric', 'min:0', 'max:100', 'multiple_of:5'],
    ]);
});

it('composes the author\'s own rules after v5\'s, for the value and for each value', function (): void {
    expect(sliderRules(Slider::make('a')->rule('gt:0')))->toBe(['a' => ['required', 'numeric', 'min:0', 'max:100', 'gt:0']])
        ->and(sliderRules(Slider::make('a')->default([1, 2])->nestedRecursiveRule('distinct'))['a.*'])->toBe(['numeric', 'min:0', 'max:100', 'distinct']);
});

it('validates a submission against those rules: a forged count, shape and place are refused, a real one passes', function (array $body, bool $passes): void {
    $rules = sliderRules(Slider::make('price')->default([20, 70])->decimalPlaces(1));

    expect(validator($body, $rules)->passes())->toBe($passes);
})->with([
    'the two handles' => [['price' => [20.5, 70]], true],
    'a third value' => [['price' => [20, 70, 90]], false],
    'a scalar' => [['price' => 20], false],
    'keyed, not a list' => [['price' => ['a' => 20, 'b' => 70]], false],
    'past the maximum' => [['price' => [20, 101]], false],
    'an unrounded value' => [['price' => [20.25, 70]], false],
]);

// The composed request pushes the posted body into the form, through each
// field's fill, before the rules are read. A slider's shape therefore cannot be
// read off its state, or a posted scalar would earn a range slider scalar rules
// and a posted third value would earn `size:3`. v5 reads it off the state
// (`isMultiple()`); Oriel reads the author's default (ADR-0105 D5).
it('keeps the shape the author declared, whatever the body posts', function (mixed $posted): void {
    $form = Form::make('/prices')->schema([Slider::make('price')->default([20, 70])]);
    $request = Request::create('/prices', 'POST', ['price' => $posted]);

    expect(validator($request->all(), $form->getValidationRules($request))->passes())->toBeFalse();
})->with([
    'a scalar' => [20],
    'a third value' => [[20, 70, 90]],
    'one value' => [[20]],
]);

it('fills only a value that fits the declared shape', function (): void {
    $form = Form::make('/prices')->schema([
        Slider::make('pair')->default([0, 100]),
        Slider::make('single')->default(5),
        Slider::make('undeclared'),
    ])->fill(['pair' => 40, 'single' => [1, 2], 'undeclared' => [3, 4]]);
    $children = Envelope::make($form)->toArray()['schema']['children'];

    expect($children[0]['props']['default'])->toBe([0, 100])
        ->and($children[1]['props']['default'])->toBe(5)
        ->and($children[2]['props'])->not->toHaveKey('default');
});

// The review's F5, and measured against noUiSlider 15.8.1 itself (ADR-0105 D5):
// it counts steps from the minimum, rounds a padded end to its NEAREST step even
// past the padding, and reaches the maximum exactly only with no end padding.
// v5's `multiple_of` counts from zero and its padded `max:` refuses such values.
it('accepts exactly the values noUiSlider can land on', function (Closure $build, array $landable, array $not): void {
    $rules = sliderRules($build());

    foreach ($landable as $value) {
        expect(validator(['a' => $value], $rules)->passes())->toBeTrue("{$value} is landable");
    }

    foreach ($not as $value) {
        expect(validator(['a' => $value], $rules)->passes())->toBeFalse("{$value} is not landable");
    }
})->with([
    'steps counted from the minimum' => [fn () => Slider::make('a')->range(5, 95)->step(10), [5, 15, 55, 95], [10, 20, 100]],
    'an off-step maximum reached by End' => [fn () => Slider::make('a')->range(0, 95)->step(10), [0, 90, 95], [93, 100]],
    'padding rounded to the nearest step' => [fn () => Slider::make('a')->step(10)->rangePadding(15), [20, 50, 90], [10, 85, 100]],
    'padding rounded down past itself' => [fn () => Slider::make('a')->step(10)->rangePadding(12), [10, 90], [0, 100]],
    'padding smaller than half a step' => [fn () => Slider::make('a')->step(5)->rangePadding(2), [0, 100], [2, 98]],
    'end padding forbids the off-step maximum' => [fn () => Slider::make('a')->range(0, 95)->step(10)->rangePadding([0, 3]), [90], [95]],
    'a fractional minimum' => [fn () => Slider::make('a')->range(5.5, 20)->step(1), [5.5, 6.5, 19.5, 20], [6, 7]],
]);

it('keeps v5\'s own rule where it agrees with noUiSlider', function (): void {
    expect(sliderRules(Slider::make('a')->step(10))['a'])->toBe(['required', 'numeric', 'min:0', 'max:100', 'multiple_of:10'])
        ->and(sliderRules(Slider::make('a')->step(1))['a'])->toBe(['required', 'numeric', 'min:0', 'max:100', 'integer']);
});

// A non-linear track steps per section, which the server cannot know, as v5
// says; v5 still derived the whole track's `multiple_of`, refusing a section's
// own steps.
it('derives no step rule on a non-linear track', function (): void {
    expect(sliderRules(Slider::make('a')->step(10)->nonLinearPoints(['50%' => [60, 5]]))['a'])->toBe(['required', 'numeric', 'min:0', 'max:100']);
});

// The review's F9 and F8.
it('refuses a step that is not above zero, and allows a maximum difference on a non-linear track', function (): void {
    expect(fn () => sliderProps(Slider::make('a')->step(0)))->toThrow(InvalidArgumentException::class, 'needs a step above zero')
        ->and(fn () => sliderProps(Slider::make('a')->step(-5)))->toThrow(InvalidArgumentException::class, 'needs a step above zero')
        ->and(sliderProps(Slider::make('a')->default([10, 60])->nonLinearPoints(['50%' => 20])->maxDifference(30))['maxDifference'])->toBe(30);
});

// The review's second pass. Each landable value below was produced by a real
// noUiSlider 15.8.1 instance (happy-dom), and each refused one was not.
it('mirrors noUiSlider\'s own arithmetic at the padded ends and past them', function (Closure $build, array $landable, array $not): void {
    $rules = sliderRules($build());

    foreach ($landable as $value) {
        expect(validator(['a' => $value], $rules)->passes())->toBeTrue(json_encode($value).' is landable');
    }

    foreach ($not as $value) {
        expect(validator(['a' => $value], $rules)->passes())->toBeFalse(json_encode($value).' is not landable');
    }
})->with([
    // F1: noUiSlider rounds in percent of the track, where float ties fall
    // differently from value units: End reaches 1 here, and only 0.5 there.
    'a tie at the end that rounds up to the maximum' => [fn () => Slider::make('a')->range(0, 1)->step(0.1)->rangePadding([0.05, 0.05]), [0.1, 1], [0]],
    'a tie at the end that rounds down' => [fn () => Slider::make('a')->range(0.1, 0.7)->step(0.2)->rangePadding([0.1, 0.1]), [0.30000000000000004, 0.5], [0.7, 0.1]],
    // noUiSlider posts 20.000000000000004 on this track; the renderer now rounds
    // it to the step, and a client that does not is still judged by its value.
    'float noise on a track the step does not divide' => [fn () => Slider::make('a')->range(0, 95)->step(10), [20, 20.000000000000004, 74.99999999999999 + 5.000000000000001], [25]],
    // F7: a bound past twelve significant digits.
    'a very large range' => [fn () => Slider::make('a')->range(0, 1234567890123), [1234567890123], [1234567890124]],
]);

// F5: with Behavior::Unconstrained noUiSlider pads the first handle at the start
// and the last at the end only, so either may reach the other end.
it('lets an unconstrained handle reach the far end', function (): void {
    $rules = sliderRules(Slider::make('a')->default([30, 60])->rangePadding(10)->behavior([Behavior::Tap, Behavior::Unconstrained]));

    expect(validator(['a' => [10, 100]], $rules)->passes())->toBeTrue()
        ->and(validator(['a' => [0, 90]], $rules)->passes())->toBeTrue()
        ->and(validator(['a' => [0, 101]], $rules)->passes())->toBeFalse();
});

// F6: on a non-linear track noUiSlider rounds a padding to its section's step.
it('bounds a padded non-linear track at its ends, since the section rounds the padding', function (): void {
    expect(validator(['a' => 10], sliderRules(Slider::make('a')->step(10)->rangePadding(12)->nonLinearPoints(['50%' => 50])))->passes())->toBeTrue()
        ->and(validator(['a' => 90], sliderRules(Slider::make('a')->step(10)->rangePadding([0, 12])->nonLinearPoints(['50%' => [50, 10]])))->passes())->toBeTrue()
        // A second section stepping by 5 lands End on 95 (measured), where the
        // linear arithmetic, which ignores the section, would stop at 90.
        ->and(validator(['a' => 95], sliderRules(Slider::make('a')->step(10)->rangePadding([0, 7])->nonLinearPoints(['50%' => [80, 5]])))->passes())->toBeTrue();
});
