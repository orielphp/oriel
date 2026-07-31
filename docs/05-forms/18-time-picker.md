# Time picker

A time picker collects a single time of day, such as a delivery slot, with no date and no timezone. The value that reaches form state and your server is always an ISO `H:i:s` string, whichever way the field renders.

```php
use Oriel\Oriel\Schema\Components\Fields\TimePicker;

TimePicker::make('slot')
    ->label('Time slot')
```

The first argument to `make()` is the field `name`. It is the single key that ties the value in form state, the rule key in your `FormRequest`, and the Inertia error bag entry together, so it should match the attribute you validate against.

## Setting a label

By default the field shows no label. Set one with `label()`.

```php
use Oriel\Oriel\Schema\Components\Fields\TimePicker;

TimePicker::make('slot')
    ->label('Time slot')
```

## Adding placeholder text

`placeholder()` sets the prompt shown while no time is chosen.

```php
use Oriel\Oriel\Schema\Components\Fields\TimePicker;

TimePicker::make('slot')
    ->placeholder('Select a time')
```

## Adding helper text

`helperText()` renders a short line of guidance beneath the field.

```php
use Oriel\Oriel\Schema\Components\Fields\TimePicker;

TimePicker::make('slot')
    ->helperText('Slots run in your local timezone.')
```

TimePicker carries none of DatePicker's date tuners: there is no `native()` render-mode flag, no `minDate()`/`maxDate()`, no `displayFormat()`, and no `captionLayout()`. None of them mean anything without a date component, so this field does not carry the dead methods v5's own `TimePicker` inherits from its shared `DateTimePicker` base.

## Showing or hiding seconds

By default the field shows a seconds unit alongside hours and minutes, matching Filament's own default. Call `seconds(false)` to drop it when second-level precision does not matter.

```php
use Oriel\Oriel\Schema\Components\Fields\TimePicker;

TimePicker::make('slot')
    ->seconds(false)
```

## Setting the step size for each unit

`hoursStep()`, `minutesStep()`, and `secondsStep()` set how far each unit moves per increment, every one defaulting to `1`. A delivery slot booked in quarter hours only needs the minute step changed.

<!-- oriel:parity nodes/time-picker.json -->
```php
use Oriel\Oriel\Schema\Components\Fields\TimePicker;

TimePicker::make('slot')
    ->label('Time slot')
    ->placeholder('Select a time')
    ->minutesStep(15)
    ->seconds(false)
```

## Setting an initial time

`default()` sets the initial time, an ISO `H:i:s` string. When you omit it, the field starts empty.

```php
use Oriel\Oriel\Schema\Components\Fields\TimePicker;

TimePicker::make('slot')
    ->default('14:30:00')
```

## Marking the field as required

`required()` renders an asterisk next to the label to signal that a time is expected. This is a visual indicator only; the rule that actually rejects an empty submission lives in your `FormRequest`. See [Validation](07-validation.md).

```php
use Oriel\Oriel\Schema\Components\Fields\TimePicker;

TimePicker::make('slot')
    ->required()
```

## Disabling the field

`disabled()` prevents interaction and stops the field from contributing a value.

```php
use Oriel\Oriel\Schema\Components\Fields\TimePicker;

TimePicker::make('slot')
    ->disabled()
```

Design rationale: ADR-0049 (leaf-field ride-along), riding [ADR-0027 Form field wave](../adr/0027-form-field-wave.md) and [ADR-0005 Forms wire protocol](../adr/0005-forms-wire-protocol.md).

Related pages: [Date-time picker](17-date-time-picker.md), [Date picker](08-date-picker.md), [Validation](07-validation.md).
