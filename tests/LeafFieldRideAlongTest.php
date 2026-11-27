<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Components\Fields\ColorPicker;
use Oriel\Oriel\Schema\Components\Fields\DateTimePicker;
use Oriel\Oriel\Schema\Components\Fields\Hidden;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Fields\TimePicker;

it('builds a native date-time picker, omitting every tuner at its default', function () {
    expect(DateTimePicker::make('appointment')->label('Appointment')->toNode())->toBe([
        'type' => 'date-time-picker',
        'props' => ['name' => 'appointment', 'label' => 'Appointment'],
    ]);
});

it('emits native false only when the calendar is elected', function () {
    expect(DateTimePicker::make('appointment')->native(false)->toNode()['props'])
        ->toBe(['name' => 'appointment', 'label' => 'Appointment', 'native' => false])
        ->and(DateTimePicker::make('appointment')->native()->toNode()['props'])
        ->toBe(['name' => 'appointment', 'label' => 'Appointment']);
});

it('carries the shared date bounds and display format reused from HasDateTuners', function () {
    expect(DateTimePicker::make('appointment')->minDate('2026-01-01')->maxDate('2026-12-31')->displayFormat('d/m/Y H:i')->toNode()['props'])
        ->toBe([
            'name' => 'appointment',
            'label' => 'Appointment',
            'minDate' => '2026-01-01',
            'maxDate' => '2026-12-31',
            'displayFormat' => 'd/m/Y H:i',
        ]);
});

it('rejects an unknown caption layout, proving the shared HasDateTuners trait wiring', function () {
    DateTimePicker::make('appointment')->captionLayout('decade');
})->throws(InvalidArgumentException::class);

it('emits the time tuners only when they differ from their defaults', function () {
    expect(DateTimePicker::make('appointment')->seconds(false)->toNode()['props'])
        ->toBe(['name' => 'appointment', 'label' => 'Appointment', 'seconds' => false])
        ->and(DateTimePicker::make('appointment')->seconds()->toNode()['props'])
        ->toBe(['name' => 'appointment', 'label' => 'Appointment'])
        ->and(DateTimePicker::make('appointment')->hoursStep(2)->minutesStep(15)->secondsStep(30)->toNode()['props'])
        ->toBe([
            'name' => 'appointment',
            'label' => 'Appointment',
            'hoursStep' => 2,
            'minutesStep' => 15,
            'secondsStep' => 30,
        ])
        ->and(DateTimePicker::make('appointment')->hoursStep()->minutesStep()->secondsStep()->toNode()['props'])
        ->toBe(['name' => 'appointment', 'label' => 'Appointment']);
});

it('omits an empty date-time default and emits a set one', function () {
    expect(DateTimePicker::make('appointment')->default('')->toNode())
        ->toBe(['type' => 'date-time-picker', 'props' => ['name' => 'appointment', 'label' => 'Appointment']])
        ->and(DateTimePicker::make('appointment')->default('2026-08-01T14:30:00')->toNode()['props'])
        ->toBe(['name' => 'appointment', 'label' => 'Appointment', 'default' => '2026-08-01T14:30:00']);
});

it('builds a time picker, omitting every tuner at its default', function () {
    expect(TimePicker::make('slot')->label('Time slot')->toNode())->toBe([
        'type' => 'time-picker',
        'props' => ['name' => 'slot', 'label' => 'Time slot'],
    ]);
});

it('emits the time picker tuners only when they differ from their defaults', function () {
    expect(TimePicker::make('slot')->seconds(false)->minutesStep(15)->toNode()['props'])
        ->toBe(['name' => 'slot', 'label' => 'Slot', 'seconds' => false, 'minutesStep' => 15])
        ->and(TimePicker::make('slot')->seconds()->hoursStep()->minutesStep()->secondsStep()->toNode()['props'])
        ->toBe(['name' => 'slot', 'label' => 'Slot']);
});

it('omits an empty time default and emits a set one', function () {
    expect(TimePicker::make('slot')->default('')->toNode())
        ->toBe(['type' => 'time-picker', 'props' => ['name' => 'slot', 'label' => 'Slot']])
        ->and(TimePicker::make('slot')->default('14:30:00')->toNode()['props'])
        ->toBe(['name' => 'slot', 'label' => 'Slot', 'default' => '14:30:00']);
});

it('carries a native switch, which is not a date tuner', function () {
    // v5 sits CanBeNative on the DateTimePicker base and lets getType() pick `time` from the same
    // flag, so a native <input type="time"> is this field's default rendering.
    expect(method_exists(TimePicker::class, 'native'))->toBeTrue()
        ->and(TimePicker::make('slot')->native(false)->toNode()['props'])->toBe(['name' => 'slot', 'label' => 'Slot', 'native' => false])
        ->and(TimePicker::make('slot')->native()->toNode()['props'])->toBe(['name' => 'slot', 'label' => 'Slot']);
});

it('carries none of DatePicker\'s date tuners', function () {
    expect(method_exists(TimePicker::class, 'minDate'))->toBeFalse()
        ->and(method_exists(TimePicker::class, 'maxDate'))->toBeFalse()
        ->and(method_exists(TimePicker::class, 'displayFormat'))->toBeFalse()
        ->and(method_exists(TimePicker::class, 'captionLayout'))->toBeFalse();
});

it('builds a color picker, omitting format at its hex default', function () {
    expect(ColorPicker::make('brand_color')->label('Brand color')->toNode())->toBe([
        'type' => 'color-picker',
        'props' => ['name' => 'brand_color', 'label' => 'Brand color'],
    ]);
});

it('emits the format only away from its hex default, through each sugar setter', function () {
    expect(ColorPicker::make('brand_color')->hex()->toNode()['props'])
        ->toBe(['name' => 'brand_color', 'label' => 'Brand color'])
        ->and(ColorPicker::make('brand_color')->hsl()->toNode()['props'])
        ->toBe(['name' => 'brand_color', 'label' => 'Brand color', 'format' => 'hsl'])
        ->and(ColorPicker::make('brand_color')->rgb()->toNode()['props'])
        ->toBe(['name' => 'brand_color', 'label' => 'Brand color', 'format' => 'rgb'])
        ->and(ColorPicker::make('brand_color')->rgba()->toNode()['props'])
        ->toBe(['name' => 'brand_color', 'label' => 'Brand color', 'format' => 'rgba']);
});

it('rejects an unknown color format, naming the legal set', function () {
    ColorPicker::make('brand_color')->format('hsla');
})->throws(InvalidArgumentException::class, 'hex, hsl, rgb, rgba');

it('builds a hidden field carrying only its name', function () {
    expect(Hidden::make('token')->toNode())->toBe([
        'type' => 'hidden',
        'props' => ['name' => 'token'],
    ]);
});

it('still carries the shared field props a control-less field can meaningfully use', function () {
    expect(Hidden::make('token')->disabled()->toNode()['props'])
        ->toBe(['name' => 'token', 'disabled' => true]);
});

it('refuses a label, since it renders no control to draw one on', function () {
    Hidden::make('token')->label('Token');
})->throws(InvalidArgumentException::class, 'renders no control');

it('refuses helper text, since it renders no control to draw it beneath', function () {
    Hidden::make('token')->helperText('Do not edit.');
})->throws(InvalidArgumentException::class, 'renders no control');

it('refuses every other setter that dresses the field frame, by name', function (string $method, array $arguments) {
    expect(fn () => Hidden::make('token')->{$method}(...$arguments))
        ->toThrow(InvalidArgumentException::class, "Hidden renders no control and no field frame, so {$method}() would never be drawn. Remove the call, or use a visible field.");

    // The positive control: the same call dresses a visible field.
    expect(TextInput::make('token')->{$method}(...$arguments))->toBeInstanceOf(TextInput::class);
})->with([
    'hint' => ['hint', ['Shown nowhere']],
    'hintIcon' => ['hintIcon', ['info']],
    'hintColor' => ['hintColor', ['danger']],
    'hiddenLabel' => ['hiddenLabel', []],
    'inlineLabel' => ['inlineLabel', []],
    'aboveLabel' => ['aboveLabel', [[]]],
    'belowLabel' => ['belowLabel', [[]]],
    'beforeLabel' => ['beforeLabel', [[]]],
    'afterLabel' => ['afterLabel', [[]]],
    'aboveContent' => ['aboveContent', [[]]],
    'belowContent' => ['belowContent', [[]]],
    'beforeContent' => ['beforeContent', [[]]],
    'afterContent' => ['afterContent', [[]]],
    'aboveErrorMessage' => ['aboveErrorMessage', [[]]],
    'belowErrorMessage' => ['belowErrorMessage', [[]]],
]);

it('refuses the field wrapper bag when it serializes, since there is no wrapper', function () {
    expect(fn () => Hidden::make('token')->extraFieldWrapperAttributes(['data-x' => '1'])->toNode())
        ->toThrow(InvalidArgumentException::class, 'Hidden renders no control and no field frame, so extraFieldWrapperAttributes() would never be drawn. Remove the call, or use a visible field.')
        ->and(TextInput::make('token')->extraFieldWrapperAttributes(['data-x' => '1'])->toNode()['props'])->toHaveKey('extraFieldWrapperAttributes');
});

it('carries a value on a Hidden and a ColorPicker, which is what each is for', function () {
    expect(Hidden::make('token')->default('csrf-abc123')->toNode()['props'])
        ->toBe(['name' => 'token', 'default' => 'csrf-abc123'])
        ->and(ColorPicker::make('brand')->default('#0f172a')->toNode()['props'])
        ->toBe(['name' => 'brand', 'label' => 'Brand', 'default' => '#0f172a'])
        // The empty default is the omitted wire default on both.
        ->and(Hidden::make('token')->default('')->toNode()['props'])->toBe(['name' => 'token']);
});
