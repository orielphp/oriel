# Time picker

A time picker collects a single time of day, such as a delivery slot, with no date and no timezone. The value that reaches form state and your server is `H:i:s` by default (`09:30:00`), shortened to `H:i` by `seconds(false)`. Whichever it is, your `FormRequest` names exactly that with `date_format`. See [Choosing the stored format](#choosing-the-stored-format) and [The format your FormRequest names](#the-format-your-formrequest-names) below.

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
    ->format('H:i:s')
```

## Setting an initial time

`default()` sets the initial time, a string in whichever format the field stores (`H:i:s` unless `seconds(false)` or `format()` says otherwise). When you omit it, the field starts empty.

```php
use Oriel\Oriel\Schema\Components\Fields\TimePicker;

TimePicker::make('slot')
    ->default('14:30:00')
```

## Marking the field as required

`required()` renders an asterisk next to the label to signal that a time is expected. The rule that rejects an empty submission lives in your `FormRequest`, which is also where this declaration lands when that request [composes the schema's rules](07-validation.md#composing-rules-from-the-schema). See [Validation](07-validation.md).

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

## Choosing the stored format

`format()` accepts `H:i:s` or `H:i`. Both are what `seconds()` already derives on its own, so most fields never need this call: `seconds(false)` stores `H:i` and the default stores `H:i:s`.

The one thing `format()` buys you is the legal mismatch. A `TIME` column often wants three components even when the reader only picks hours and minutes, and this is how you ask for that:

```php
use Oriel\Oriel\Schema\Components\Fields\TimePicker;

// Edits to the minute, stores 09:30:00.
TimePicker::make('slot')
    ->seconds(false)
    ->format('H:i:s')
```

The reverse is refused when you build the field. `format('H:i')` while the seconds unit is still shown would discard the reader's seconds on every write, so instead of storing a value that silently loses data, the field tells you to hide the unit too.

Declaring the format also pins it. If someone later flips `seconds()` on a field that names its format, the field refuses to build rather than quietly changing the string your validation rule was written against.

## The format your FormRequest names

Oriel never sees your form's submit, so the format above is a contract your `FormRequest` enforces:

```php
namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class DeliveryRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            // the default
            'slot' => ['required', 'date_format:H:i:s'],
            // ->seconds(false)
            'reminder_at' => ['nullable', 'date_format:H:i'],
        ];
    }
}
```

Use `date_format` rather than `date`, which for a bare time is not tolerant so much as wrong: `date` reads `09:30` as today at half past nine and accepts it, so a malformed time never fails. `date_format:H:i` also rejects an impossible `25:70`, which a tolerant parse rolls forward into the next day. Add `nullable` to every optional field: `date_format` alone passes an empty string but fails an explicit `null`.

Related pages: [Date-time picker](17-date-time-picker.md), [Date picker](08-date-picker.md), [Validation](07-validation.md).
