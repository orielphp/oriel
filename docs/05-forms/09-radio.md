# Radio

A radio group presents a fixed list of options as round buttons and lets the user pick exactly one. The value that reaches form state and your server is a scalar matching one option's value, the same value typing [Select](04-select.md) gives you.

```php
use Oriel\Oriel\Schema\Components\Fields\Radio;

Radio::make('plan')
    ->label('Plan')
    ->options(['free' => 'Free', 'pro' => 'Pro'])
```

The first argument to `make()` is the field `name`. It is the single key that ties the value in form state, the rule key in your `FormRequest`, and the Inertia error bag entry together, so it should match the attribute you validate against.

## Defining the options

Pass an associative array of value to label to `options()`, exactly as you would for [Select](04-select.md). `options()` accepts the same shapes there: an associative map of value to label, a plain list of scalars whose entries serve as both value and label, an explicit list of `['value' => ..., 'label' => ...]` pairs when a value must keep a specific numeric or string type, or a closure returning any of those shapes. See [Select](04-select.md) for a full rundown of each shape.

```php
use Oriel\Oriel\Schema\Components\Fields\Radio;

Radio::make('size')
    ->options(['sm' => 'Small', 'md' => 'Medium', 'lg' => 'Large'])
```

## Adding a description to an option

`descriptions()` renders a short line of helper text beneath a specific option, keyed by that option's value.

```php
use Oriel\Oriel\Schema\Components\Fields\Radio;

Radio::make('plan')
    ->options(['free' => 'Free', 'pro' => 'Pro'])
    ->descriptions(['pro' => 'For power users'])
```

## Setting a label

By default the field shows no label. Set one with `label()`.

```php
use Oriel\Oriel\Schema\Components\Fields\Radio;

Radio::make('plan')
    ->label('Plan')
    ->options(['free' => 'Free', 'pro' => 'Pro'])
```

## Adding helper text

`helperText()` renders a short line of guidance beneath the field.

```php
use Oriel\Oriel\Schema\Components\Fields\Radio;

Radio::make('plan')
    ->options(['free' => 'Free', 'pro' => 'Pro'])
    ->helperText('You can change this later.')
```

## Laying the options out inline

`inline()` lays the options side by side rather than stacked vertically.

```php
use Oriel\Oriel\Schema\Components\Fields\Radio;

Radio::make('plan')
    ->options(['free' => 'Free', 'pro' => 'Pro'])
    ->inline()
```

## Using the yes or no shorthand

`boolean()` is a shorthand for a two option yes or no radio group. It populates the options with the integers `1` and `0` rather than strings, so pair it with a `boolean` rule in your `FormRequest` rather than an `in:` rule. Call it with no arguments for the default localized labels, or pass a true label and a false label to override them.

```php
use Oriel\Oriel\Schema\Components\Fields\Radio;

Radio::make('newsletter')
    ->label('Receive our newsletter?')
    ->boolean('Yes please', 'No thanks')
```

## Setting an initial selection

`default()` selects one option before the user interacts with the field. The value must match one of the option values.

<!-- oriel:parity nodes/radio.json -->
```php
use Oriel\Oriel\Schema\Components\Fields\Radio;

Radio::make('plan')
    ->label('Plan')
    ->options(['free' => 'Free', 'pro' => 'Pro'])
    ->descriptions(['pro' => 'For power users'])
    ->inline()
    ->default('free')
```

When you omit `default()`, the field starts with no selection.

## Marking the field as required

`required()` renders an asterisk next to the label to signal that a choice is expected.

```php
use Oriel\Oriel\Schema\Components\Fields\Radio;

Radio::make('plan')
    ->options(['free' => 'Free', 'pro' => 'Pro'])
    ->required()
```

This is a visual indicator only. The rule that actually rejects an empty submission lives in your `FormRequest`. See [Validation](../forms/validation.mdx).

## Validating as the user chooses

`live()` validates the field the moment the user picks an option, rather than waiting for submission. Live validation runs through Laravel Precognition, so the route that receives the form needs the `HandlePrecognitiveRequests` middleware. See [Validation](../forms/validation.mdx).

```php
use Oriel\Oriel\Schema\Components\Fields\Radio;

Radio::make('plan')
    ->options(['free' => 'Free', 'pro' => 'Pro'])
    ->required()
    ->live(onBlur: true)
```

## Disabling the field

`disabled()` prevents interaction and stops the field from contributing a value.

```php
use Oriel\Oriel\Schema\Components\Fields\Radio;

Radio::make('plan')
    ->options(['free' => 'Free', 'pro' => 'Pro'])
    ->disabled()
```

Design rationale: [ADR-0027 Form field wave](../adr/0027-form-field-wave.md), [ADR-0006 Choice fields](../adr/0006-choice-fields.md), and [ADR-0005 Forms wire protocol](../adr/0005-forms-wire-protocol.md).

Related pages: [Forms getting started](../forms/overview.mdx), [Validation](../forms/validation.mdx), [Select](04-select.md), [Toggle buttons](28-toggle-buttons.md), [Checkbox list](10-checkbox-list.md).
