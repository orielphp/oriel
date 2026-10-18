# Date picker

A date picker collects a single calendar date, such as a birthday or a booking day. The value that reaches form state and your server is always an ISO `Y-m-d` string, with no time component and no timezone, whichever way the field renders. That string is the field's storage contract, and your `FormRequest` names it with `date_format:Y-m-d`. See [The format your FormRequest names](#the-format-your-formrequest-names) below.

Unlike the date-time and time pickers, this field has no `format()`. A date-only value has exactly one storage shape, so there is nothing to choose. When you want a reader to SEE a date differently, that is `displayFormat()`, and when a column stores something other than an ISO date, an accessor on your model is the place to convert it.

```php
use Oriel\Oriel\Schema\Components\Fields\DatePicker;

DatePicker::make('birthday')
    ->label('Birthday')
```

The first argument to `make()` is the field `name`. It is the single key that ties the value in form state, the rule key in your `FormRequest`, and the Inertia error bag entry together, so it should match the attribute you validate against.

## Setting a label

By default the field shows no label. Set one with `label()`.

```php
use Oriel\Oriel\Schema\Components\Fields\DatePicker;

DatePicker::make('birthday')
    ->label('Birthday')
```

## Adding placeholder text

`placeholder()` sets the prompt shown while no date is chosen.

```php
use Oriel\Oriel\Schema\Components\Fields\DatePicker;

DatePicker::make('birthday')
    ->placeholder('Select a date')
```

## Adding helper text

`helperText()` renders a short line of guidance beneath the field.

```php
use Oriel\Oriel\Schema\Components\Fields\DatePicker;

DatePicker::make('birthday')
    ->helperText('We use this to send you a card.')
```

## Choosing a native input or a calendar

The render mode is a deliberate polarity. With no call at all, a date picker renders the browser's own `<input type="date">`, so the picker, its formatting, and its locale behavior all come from the user's browser. This is the default.

```php
use Oriel\Oriel\Schema\Components\Fields\DatePicker;

// Default (no native call): the browser's native date input.
DatePicker::make('birthday')
    ->label('Birthday')
```

Calling `native(false)` is the single opt-in that swaps to a bundled calendar instead. (`native()` and `native(true)` are both the same as the default and stay on the native input, so `native(false)` is the only call that changes the render.)

```php
use Oriel\Oriel\Schema\Components\Fields\DatePicker;

// native(false): the bundled calendar.
DatePicker::make('reminder')
    ->native(false)
```

The value sent to the server is always an ISO `Y-m-d` string either way, so switching between the two never changes what your `FormRequest` receives.

The calendar's trigger button always carries a small calendar icon, so an empty field without a `placeholder()` still reads as a date field rather than a blank button. The icon is decorative. The button's accessible name is always the field's label, never the icon or the placeholder.

The native input's own picker follows your application's light or dark theme with no host CSS. The field scopes the CSS `color-scheme` onto the input, so the operating system paints the popup calendar and the little calendar glyph to match the current theme, dark chrome in dark mode and light chrome in light mode. The bundled calendar (`native(false)`) is themed by the shipped styles the same way.

## Restricting the selectable range

`minDate()` and `maxDate()` bound the selectable dates, each an ISO `Y-m-d` string. On a native input they become its `min` and `max` attributes, and on a calendar they gray out the dates outside the range.

```php
use Oriel\Oriel\Schema\Components\Fields\DatePicker;

DatePicker::make('birthday')
    ->minDate('1900-01-01')
    ->maxDate('2025-12-31')
```

## Formatting the calendar's display

`displayFormat()` sets how the calendar shows a picked date, using PHP date tokens such as `d/m/Y`. It applies to the calendar only. The native input's display is owned by the browser, so `displayFormat()` has no effect unless you also call `native(false)`.

It changes only what the reader sees. The value your server receives is the ISO `Y-m-d` string either way, so a `displayFormat()` never changes the rule you validate with.

The supported tokens are `d j m n M F Y y D l` for dates and `H G i s h g A a` for times, plus a backslash to escape a literal character. Anything else is refused when you declare it, rather than rendered as a stray letter inside a date. Month and weekday names follow the reader's own locale.

Putting a label, a placeholder, a calendar, a range, and a display format together looks like this.

<!-- oriel:parity nodes/date-picker.json -->
```php
use Oriel\Oriel\Schema\Components\Fields\DatePicker;

DatePicker::make('birthday')
    ->label('Birthday')
    ->placeholder('Select a date')
    ->native(false)
    ->minDate('1900-01-01')
    ->maxDate('2025-12-31')
    ->displayFormat('d/m/Y')
```

## Reaching a far-off date quickly

By default the calendar's caption is a plain month and year label with previous and next arrows, so a distant date such as a 1990 birthday sits many taps away. `captionLayout()` turns the month and year into dropdown selectors, so any date is a couple of clicks off. Pass `month-and-year` (the bare call's default), `month-only`, or `year-only`.

```php
use Oriel\Oriel\Schema\Components\Fields\DatePicker;

DatePicker::make('birthday')
    ->native(false)
    ->captionLayout('month-and-year')
```

The browser owns the native input's own calendar, so `captionLayout()` is inert unless you also call `native(false)`.

## Setting an initial date

`default()` sets the initial date, an ISO `Y-m-d` string. When you omit it, the field starts empty.

```php
use Oriel\Oriel\Schema\Components\Fields\DatePicker;

DatePicker::make('birthday')
    ->default('1990-01-01')
```

## Marking the field as required

`required()` renders an asterisk next to the label to signal that a date is expected.

```php
use Oriel\Oriel\Schema\Components\Fields\DatePicker;

DatePicker::make('birthday')
    ->required()
```

This is a visual indicator only. The rule that actually rejects an empty submission lives in your `FormRequest`. See [Validation](../forms/validation.mdx).

## Validating as the user chooses

`live()` validates the field the moment the user picks a date, rather than waiting for submission. Live validation runs through Laravel Precognition, so the route that receives the form needs the `HandlePrecognitiveRequests` middleware. See [Validation](../forms/validation.mdx).

```php
use Oriel\Oriel\Schema\Components\Fields\DatePicker;

DatePicker::make('birthday')
    ->required()
    ->live(onBlur: true)
```

## Disabling the field

`disabled()` prevents interaction and stops the field from contributing a value.

```php
use Oriel\Oriel\Schema\Components\Fields\DatePicker;

DatePicker::make('birthday')
    ->disabled()
```

Design rationale: [ADR-0027 Form field wave](../adr/0027-form-field-wave.md) and [ADR-0005 Forms wire protocol](../adr/0005-forms-wire-protocol.md).

## The format your FormRequest names

Oriel never sees your form's submit. The browser posts straight to your route, so the storage format above is a contract your `FormRequest` enforces, and `date_format` is the rule that enforces it.

Use `date_format`, not `date`. A `date` rule is tolerant: it accepts almost anything Carbon can interpret, so a value in the wrong shape passes validation and lands in your column. `date_format` re-formats what it parsed and compares it back to what was submitted, which is what makes it reject an unpadded `2026-8-4` and a calendar-impossible `2026-02-30` that a tolerant parse quietly rolls forward to March.

```php
namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class BookingRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'birthday' => ['required', 'date_format:Y-m-d'],
            'reminder' => ['nullable', 'date_format:Y-m-d'],
        ];
    }
}
```

Add `nullable` to every optional date field. On its own, `date_format` treats an empty string as nothing to check and passes it, but fails an explicit `null`, so the two spellings of "no value" behave differently until `nullable` is there.

`minDate()` and `maxDate()` are browser-side bounds, exactly as `required()` is a browser-side hint. Pair them with `after_or_equal` and `before_or_equal` rules if the range has to hold on the server too.

Related pages: [Forms getting started](../forms/overview.mdx), [Validation](../forms/validation.mdx), [Select](04-select.md).
