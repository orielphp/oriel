# Text input

A text input collects a single line of text, such as a name or an email address. It is the field you reach for most often.

```php
use Oriel\Oriel\Schema\Components\Fields\TextInput;

TextInput::make('name')
    ->label('Your name')
```

The first argument to `make()` is the field `name`. It ties the value in form state, the rule key in your `FormRequest`, and any returned error together, so it should match the attribute you validate against.

## Setting a label

`label()` sets the text shown above the field.

```php
use Oriel\Oriel\Schema\Components\Fields\TextInput;

TextInput::make('email')
    ->label('Email address')
```

## Suppressing a label

`hiddenLabel()` hides a field's label visually while keeping it on the wire as the accessible name, matching the entry-side flag documented in [Infolists](../17-infolists.md#suppressing-a-label). It ships on the same shared `HasLabel` concern `label()` does, so every field type carries it, not just text input.

```php
use Oriel\Oriel\Schema\Components\Fields\TextInput;

TextInput::make('email')
    ->label('Email address')
    ->hiddenLabel()
```

## Adding placeholder text

`placeholder()` sets the greyed out hint shown inside an empty field.

```php
use Oriel\Oriel\Schema\Components\Fields\TextInput;

TextInput::make('email')
    ->placeholder('ada@example.com')
```

## Adding helper text

`helperText()` renders a short line of guidance beneath the field.

```php
use Oriel\Oriel\Schema\Components\Fields\TextInput;

TextInput::make('email')
    ->helperText('We will only use this to reply.')
```

## Setting an initial value

`default()` fills the field with a starting value before the user types.

```php
use Oriel\Oriel\Schema\Components\Fields\TextInput;

TextInput::make('country')
    ->default('United States')
```

## Marking the field as required

`required()` renders an asterisk next to the label to signal that a value is expected.

```php
use Oriel\Oriel\Schema\Components\Fields\TextInput;

TextInput::make('name')
    ->required()
```

This is a visual indicator only. The rule that rejects an empty submission lives in your `FormRequest`. See [Validation](07-validation.md).

## Validating when the field loses focus

`live()` validates the field when the user moves away from it, rather than waiting for submission. Live validation runs through Laravel Precognition, so the route that receives the form needs the `HandlePrecognitiveRequests` middleware. See [Validation](07-validation.md).

```php
use Oriel\Oriel\Schema\Components\Fields\TextInput;

TextInput::make('email')
    ->required()
    ->live(onBlur: true)
```

## Disabling the field

`disabled()` prevents interaction and stops the field from contributing a value.

```php
use Oriel\Oriel\Schema\Components\Fields\TextInput;

TextInput::make('email')
    ->disabled()
```


## Adding a prefix or a suffix

`prefix()` and `suffix()` put text on either side of the field, such as a currency symbol or a unit. `prefixIcon()` and `suffixIcon()` do the same with an icon from the icon registry, and `prefixIconColor()` / `suffixIconColor()` colour it from the shared vocabulary.

```php
use Oriel\Oriel\Schema\Components\Fields\TextInput;

TextInput::make('budget')
    ->label('Budget')
    ->prefix('$')
    ->suffix('USD')
    ->prefixIcon('hash')
    ->prefixIconColor('info')
```

Affix text is content, so it is read out normally. Affix icons are decorative and hidden from assistive technology: the field already has a label, and an announced icon would give it a second name.

The same options are available on the [select](04-select.md), the [tags input](11-tags-input.md), the [date picker](08-date-picker.md), the [date-time picker](17-date-time-picker.md), the [time picker](18-time-picker.md), the [colour picker](19-color-picker.md), and the infolist text entry, because they are one shared capability rather than seven copies.

## Limiting the length

`maxLength()` and `minLength()` set the browser's `maxlength` and `minlength` attributes.

```php
use Oriel\Oriel\Schema\Components\Fields\TextInput;

TextInput::make('name')
    ->label('Name')
    ->maxLength(80)
```

These constrain typing; they are not validation. Your FormRequest remains the authority on what the server accepts. Filament's `length()` has no equivalent here, because it adds a rule and writes no attribute at all, so there is nothing of it for a wire to carry.

## Choosing the input type and keyboard

`inputType()` sets the input's `type` attribute, from `text`, `number`, `email`, `url`, `tel` and `password`. `inputMode()` asks a touch keyboard for a particular layout, and `step()` sets the granularity of a numeric input.

```php
use Oriel\Oriel\Schema\Components\Fields\TextInput;

TextInput::make('price')
    ->label('Price')
    ->inputType('number')
    ->inputMode('decimal')
    ->step('0.01')
```

It is `inputType()` rather than Filament's `type()` because `type` already names the node's own kind in the wire protocol, the same reason a chart takes `chartType()`.

## The type shorthands

`email()`, `url()`, `tel()` and `password()` are Filament's shorthands, and each one sets the type attribute and contributes the rule Filament pairs with it.

```php
use Oriel\Oriel\Schema\Components\Fields\TextInput;

TextInput::make('email')
    ->label('Email')
    ->email()
    ->required()
```

The rule is contributed, not enforced here. Your FormRequest composes it along with everything else the field declares, so `email()` adds `email` to the rules the request already builds and the request stays the only thing that validates. Writing `inputType('email')->rule('email')` says exactly the same thing.

Each shorthand pairs with what Filament pairs with it, and nothing more. `email()` adds the `email` rule and `url()` adds `url`. `tel()` adds a regex rather than a named rule, because Laravel has no `tel` rule and Filament does not invent one; the pattern is Filament's own, and it accepts any run of digits and punctuation, validating no country, no length and no plausibility. If you want a real phone number, use the [Phone](26-phone.md) field. `password()` adds no rule at all, which is also what it does in Filament: it is the type attribute and nothing else.

Passing `false` leaves the field alone rather than resetting it to `text`, so `inputType('number')->email(false)` is still a number input.

`numeric()` and `integer()` are Filament's number shorthands. `numeric()` sets the `number` type, a decimal keyboard and `step="any"`, and contributes the `numeric` rule; `integer()` does the same with a numeric keyboard, a step of 1 and the `integer` rule beside `numeric`.

```php
use Oriel\Oriel\Schema\Components\Fields\TextInput;

TextInput::make('seats')
    ->label('Seats')
    ->integer()
    ->required()
```

A `number` input's value reaches `validated()` as a number rather than a string, cast as Filament's state cast has it: an `integer()` input's to an integer and any other to a float, so a request that posts `"42"` gets `42.0` from `numeric()` and `42` from `integer()`. See [Numbers arrive as numbers](07-validation.md#numbers-arrive-as-numbers).

## Input masks

There is no `mask()`, and there will not be one.

Filament's mask is an Alpine.js directive: the server writes an `x-mask` attribute and a JavaScript plugin rewrites the value as the user types. Oriel has no such behaviour layer, and the consequence is the part worth knowing. Filament's own documentation states that "Alpine.js will send the entire masked value to the server", which is why it also offers a separate `stripCharacters()` you have to remember to call. A masked field submits what it displays.

If you need a formatted value, format it where you can test it: accept the plain value here and normalise it in your FormRequest.

Design rationale: [ADR-0005 Forms wire protocol](../adr/0005-forms-wire-protocol.md).

Related pages: [Textarea](03-textarea.md), [Validation](07-validation.md), [Forms getting started](01-getting-started.md).
