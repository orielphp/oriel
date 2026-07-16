# Select

The select field presents a fixed list of options and binds the chosen value into form state. Options keep their order and their value types all the way to the browser, so what you author is what the user picks and what your server receives.

```php
use Oriel\Oriel\Schema\Components\Fields\Select;

Select::make('topic')
    ->label('Topic')
    ->options([
        'sales' => 'Sales',
        'support' => 'Support',
        'feedback' => 'Feedback',
    ])
```

The first argument to `make()` is the field `name`. It is the single key that ties the value in form state, the rule key in your `FormRequest`, and the Inertia error bag entry together, so it should match the attribute you validate against.

## Defining the options

Pass an associative array of value to label to `options()`. The array key is the value stored in form state and sent to the server, and the array value is the label shown to the user. Option order is significant and is preserved exactly as you write it.

```php
use Oriel\Oriel\Schema\Components\Fields\Select;

Select::make('country')
    ->options([
        'us' => 'United States',
        'gb' => 'United Kingdom',
        'de' => 'Germany',
    ])
```

## Using each option as its own value

When the value and the label are the same, pass a plain list of strings to `options()`. Each entry becomes both the value stored in form state and the label shown to the user, so `->options(['Small', 'Medium', 'Large'])` stores `Small`, `Medium`, or `Large`. This is the shortest way to define options whose value needs no separate spelling.

```php
use Oriel\Oriel\Schema\Components\Fields\Select;

Select::make('size')
    ->options(['Small', 'Medium', 'Large'])
```

## Preserving value types with explicit pairs

An associative array key is always a string, and PHP coerces integer like keys in ways that are easy to get wrong. When a value must keep an exact numeric or string type, pass an explicit list of value and label pairs instead. Each pair is used as written.

```php
use Oriel\Oriel\Schema\Components\Fields\Select;

Select::make('priority')
    ->options([
        ['value' => 1, 'label' => 'Low'],
        ['value' => 2, 'label' => 'Medium'],
        ['value' => 3, 'label' => 'High'],
    ])
```

Here the values reach the server as the integers `1`, `2`, and `3`.

## Deferring the options with a closure

Pass a closure to `options()` instead of a plain array when the options are not known until the field actually serializes, such as a list read from configuration. It runs once, on the server, and its return value normalizes exactly as a plain array would.

```php
use Oriel\Oriel\Schema\Components\Fields\Select;

Select::make('topic')
    ->label('Topic')
    ->options(fn () => config('support.topics'))
```

See [Closures](../13-closures.md) for how a closure resolves and which other props accept one.

## Setting a label

By default the field shows no label. Set one with `label()`.

```php
use Oriel\Oriel\Schema\Components\Fields\Select;

Select::make('topic')
    ->label('What can we help with?')
    ->options(['sales' => 'Sales', 'support' => 'Support'])
```

## Adding placeholder text

`placeholder()` sets the prompt shown while nothing is selected. It disappears once the user chooses a value.

```php
use Oriel\Oriel\Schema\Components\Fields\Select;

Select::make('topic')
    ->placeholder('What is this about?')
    ->options(['sales' => 'Sales', 'support' => 'Support'])
```

## Adding helper text

`helperText()` renders a short line of guidance beneath the field.

```php
use Oriel\Oriel\Schema\Components\Fields\Select;

Select::make('topic')
    ->helperText('Pick the closest match.')
    ->options(['sales' => 'Sales', 'support' => 'Support'])
```

## Setting an initial selection

`default()` selects one option before the user interacts with the field. The value must match one of the option values.

```php
use Oriel\Oriel\Schema\Components\Fields\Select;

Select::make('country')
    ->options(['us' => 'United States', 'gb' => 'United Kingdom'])
    ->default('gb')
```

When you omit `default()`, the field starts with no selection and the placeholder shows.

## Marking the field as required

`required()` renders an asterisk next to the label to signal that a choice is expected.

```php
use Oriel\Oriel\Schema\Components\Fields\Select;

Select::make('topic')
    ->options(['sales' => 'Sales', 'support' => 'Support'])
    ->required()
```

This is a visual indicator only. The rule that actually rejects an empty submission lives in your `FormRequest`. See [Validation](07-validation.md).

## Validating as the user chooses

`live()` validates the field the moment the user picks a value, rather than waiting for submission. Live validation runs through Laravel Precognition, so the route that receives the form needs the `HandlePrecognitiveRequests` middleware. See [Validation](07-validation.md).

```php
use Oriel\Oriel\Schema\Components\Fields\Select;

Select::make('topic')
    ->options(['sales' => 'Sales', 'support' => 'Support'])
    ->required()
    ->live()
```

## Disabling the field

`disabled()` prevents interaction and stops the field from contributing a value.

```php
use Oriel\Oriel\Schema\Components\Fields\Select;

Select::make('topic')
    ->options(['sales' => 'Sales', 'support' => 'Support'])
    ->disabled()
```

Design rationale: [ADR-0006 Choice fields](../adr/0006-choice-fields.md) and [ADR-0005 Forms wire protocol](../adr/0005-forms-wire-protocol.md).

Related pages: [Forms getting started](01-getting-started.md), [Validation](07-validation.md), [Checkbox](05-checkbox.md), [Toggle](06-toggle.md).
