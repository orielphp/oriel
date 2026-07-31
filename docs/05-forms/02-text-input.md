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

Design rationale: [ADR-0005 Forms wire protocol](../adr/0005-forms-wire-protocol.md).

Related pages: [Textarea](03-textarea.md), [Validation](07-validation.md), [Forms getting started](01-getting-started.md).
