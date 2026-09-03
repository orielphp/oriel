# Date-time picker

A date-time picker collects a single calendar date together with a time of day, such as an appointment slot. The value that reaches form state and your server is a local date-time string with no timezone. By default it is `Y-m-d H:i:s` (`2026-08-14 09:30:00`), which is a MySQL `DATETIME` literal and what Carbon's own `toDateTimeString()` produces.

Two things change that string, and both are deliberate: `seconds(false)` shortens it to `Y-m-d H:i`, and `format()` can switch the separator to the `T` the HTML5 control uses. Whichever it ends up as, your `FormRequest` names exactly that with `date_format`. See [Choosing the stored format](#choosing-the-stored-format) and [The format your FormRequest names](#the-format-your-formrequest-names) below.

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

It changes only what the reader sees, never what the field stores. The two are separate settings on purpose: `displayFormat()` is for the reader and `format()` is for your column. The supported tokens are listed on the [Date picker](08-date-picker.md#formatting-the-calendars-display) page.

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
    ->format('Y-m-d\TH:i')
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

`required()` renders an asterisk next to the label to signal that a value is expected. The rule that rejects an empty submission lives in your `FormRequest`, which is also where this declaration lands when that request [composes the schema's rules](07-validation.md#composing-rules-from-the-schema). See [Validation](07-validation.md).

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

## Choosing the stored format

`format()` sets the string this field reads and writes. It accepts four values, and each is a format the field can compose on both sides:

| `format()` | Stored value | When |
| --- | --- | --- |
| `Y-m-d H:i:s` | `2026-08-14 09:30:00` | The default. A MySQL `DATETIME` literal. |
| `Y-m-d H:i` | `2026-08-14 09:30` | What `seconds(false)` derives on its own. |
| `Y-m-d\TH:i:s` | `2026-08-14T09:30:00` | An ISO-8601 local string, and what the browser's own control uses. |
| `Y-m-d\TH:i` | `2026-08-14T09:30` | The same, to the minute. |

```php
use Oriel\Oriel\Schema\Components\Fields\DateTimePicker;

DateTimePicker::make('follow_up_at')
    ->format('Y-m-d\TH:i:s')
```

Note the backslash. In a PHP date format `\T` escapes a literal `T`, and it has to be written that way in your validation rule too.

You usually do not need this call. The default matches what an Eloquent `datetime` cast writes and what a `DATETIME` column expects, so reach for `format()` when a column already holds ISO-8601 strings, or when something downstream parses the value strictly.

The precision has to agree with `seconds()`. A format with no seconds beside a control that still offers a seconds unit is refused when you build the field, because every write would throw away whatever the reader picked there. The other direction is allowed: `seconds(false)` beside `format('Y-m-d H:i:s')` edits to the minute and stores `:00`, which is what a `DATETIME` column wants from a control that has no seconds box.

Arbitrary date tokens are not accepted here. A format like `d/m/Y H:i` describes how a value should LOOK, which is `displayFormat()`'s job, not how it should be stored.

## The format your FormRequest names

Oriel never sees your form's submit, so the format above is a contract your `FormRequest` enforces with `date_format`. Name the format the field actually stores, which means accounting for `seconds()` and `format()`:

```php
namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AppointmentRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            // the default
            'appointment' => ['required', 'date_format:Y-m-d H:i:s'],
            // ->seconds(false)
            'call_at' => ['nullable', 'date_format:Y-m-d H:i'],
            // ->format('Y-m-d\TH:i:s')
            'follow_up_at' => ['nullable', 'date_format:Y-m-d\TH:i:s'],
        ];
    }
}
```

Use `date_format` rather than the tolerant `date` rule. A `date` rule accepts either separator and any precision, so a mismatch between the field and your column never fails and never gets fixed. Add `nullable` to every optional field: `date_format` alone passes an empty string but fails an explicit `null`.

Related pages: [Date picker](08-date-picker.md), [Time picker](18-time-picker.md), [Validation](07-validation.md).
