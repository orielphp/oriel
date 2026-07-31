# Date-time picker

A date-time picker collects a single calendar date together with a time of day, such as an appointment slot. The value that reaches form state and your server is always an ISO local string (`Y-m-d\TH:i:s`), with no timezone, whichever way the field renders.

```php
use Oriel\Oriel\Schema\Components\Fields\DateTimePicker;

DateTimePicker::make('appointment')
    ->label('Appointment')
```

The first argument to `make()` is the field `name`. It is the single key that ties the value in form state, the rule key in your `FormRequest`, and the Inertia error bag entry together, so it should match the attribute you validate against.

## Setting a label

By default the field shows no label. Set one with `label()`.

```php
use Oriel\Oriel\Schema\Components\Fields\DateTimePicker;

DateTimePicker::make('appointment')
    ->label('Appointment')
```

## Adding placeholder text

`placeholder()` sets the prompt shown while no date and time are chosen.

```php
use Oriel\Oriel\Schema\Components\Fields\DateTimePicker;

DateTimePicker::make('appointment')
    ->placeholder('Select a date and time')
```

## Adding helper text

`helperText()` renders a short line of guidance beneath the field.

```php
use Oriel\Oriel\Schema\Components\Fields\DateTimePicker;

DateTimePicker::make('appointment')
    ->helperText('We will send a reminder an hour before.')
```

## Choosing a native input or a calendar

The render mode is the same polarity DatePicker uses. With no call at all, the field renders the browser's own `<input type="datetime-local">`. Calling `native(false)` is the single opt-in that swaps to a bundled calendar and time control instead.

```php
use Oriel\Oriel\Schema\Components\Fields\DateTimePicker;

// native(false): the bundled calendar and time control.
DateTimePicker::make('appointment')
    ->native(false)
```

The value sent to the server is always the ISO local string either way.

## Restricting the selectable range

`minDate()` and `maxDate()` bound the selectable dates, each an ISO `Y-m-d` string, exactly as they do on DatePicker.

```php
use Oriel\Oriel\Schema\Components\Fields\DateTimePicker;

DateTimePicker::make('appointment')
    ->minDate('2026-01-01')
    ->maxDate('2026-12-31')
```

## Formatting the calendar's display

`displayFormat()` sets how the calendar shows the picked date and time, using PHP date tokens such as `d/m/Y H:i`. It applies to the calendar only, exactly as on DatePicker, and has no effect unless you also call `native(false)`.

Putting a label, a placeholder, a calendar, and a range together looks like this.

<!-- oriel:parity nodes/date-time-picker.json -->
```php
use Oriel\Oriel\Schema\Components\Fields\DateTimePicker;

DateTimePicker::make('appointment')
    ->label('Appointment')
    ->placeholder('Select a date and time')
    ->native(false)
    ->minDate('2026-01-01')
    ->maxDate('2026-12-31')
    ->displayFormat('d/m/Y H:i')
    ->seconds(false)
    ->minutesStep(15)
```

## Reaching a far-off date quickly

`captionLayout()` behaves exactly as it does on DatePicker: it turns the calendar's plain month-and-year caption into dropdown selectors, one of `month-and-year` (the bare call's default), `month-only`, or `year-only`. It is inert unless you also call `native(false)`.

```php
use Oriel\Oriel\Schema\Components\Fields\DateTimePicker;

DateTimePicker::make('appointment')
    ->native(false)
    ->captionLayout('month-and-year')
```

## Showing or hiding seconds

By default the time control shows a seconds unit alongside hours and minutes, matching Filament's own default. Call `seconds(false)` to drop it when second-level precision does not matter.

```php
use Oriel\Oriel\Schema\Components\Fields\DateTimePicker;

DateTimePicker::make('appointment')
    ->seconds(false)
```

## Setting the step size for each unit

`hoursStep()`, `minutesStep()`, and `secondsStep()` set how far each unit moves per increment, every one defaulting to `1`.

```php
use Oriel\Oriel\Schema\Components\Fields\DateTimePicker;

DateTimePicker::make('appointment')
    ->hoursStep(1)
    ->minutesStep(15)
    ->secondsStep(30)
```

## Setting an initial date and time

`default()` sets the initial value, an ISO local string. When you omit it, the field starts empty.

```php
use Oriel\Oriel\Schema\Components\Fields\DateTimePicker;

DateTimePicker::make('appointment')
    ->default('2026-08-01T14:30:00')
```

## Marking the field as required

`required()` renders an asterisk next to the label to signal that a value is expected. This is a visual indicator only; the rule that actually rejects an empty submission lives in your `FormRequest`. See [Validation](07-validation.md).

```php
use Oriel\Oriel\Schema\Components\Fields\DateTimePicker;

DateTimePicker::make('appointment')
    ->required()
```

## Disabling the field

`disabled()` prevents interaction and stops the field from contributing a value.

```php
use Oriel\Oriel\Schema\Components\Fields\DateTimePicker;

DateTimePicker::make('appointment')
    ->disabled()
```

Design rationale: ADR-0049 (leaf-field ride-along), riding [ADR-0027 Form field wave](../adr/0027-form-field-wave.md) and [ADR-0005 Forms wire protocol](../adr/0005-forms-wire-protocol.md). `native()`, `minDate()`, `maxDate()`, `displayFormat()`, and `captionLayout()` live on the same shared concern DatePicker uses; DatePicker never carries a time control, so those methods stay off it.

Related pages: [Date picker](08-date-picker.md), [Time picker](18-time-picker.md), [Validation](07-validation.md).
