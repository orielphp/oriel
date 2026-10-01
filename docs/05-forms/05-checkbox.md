# Checkbox

A checkbox collects a single yes or no answer, such as accepting terms. It renders a box the user ticks.

```php
use Oriel\Oriel\Schema\Components\Fields\Checkbox;

Checkbox::make('terms')
    ->label('I accept the terms')
```

The first argument to `make()` is the field `name`, which holds a boolean value in form state.

## Checking the box by default

`default()` starts the field ticked. When you omit it, the box starts unticked.

```php
use Oriel\Oriel\Schema\Components\Fields\Checkbox;

Checkbox::make('subscribe')
    ->label('Subscribe to the newsletter')
    ->default()
```

## Shared options

A checkbox supports `label()`, `helperText()`, `required()`, `live()`, and `disabled()`, which behave as they do on a [text input](02-text-input.md). A live checkbox validates the moment it is ticked or unticked. A checkbox has no placeholder.

```php
use Oriel\Oriel\Schema\Components\Fields\Checkbox;

Checkbox::make('terms')
    ->label('I accept the terms')
    ->helperText('You must accept to continue.')
    ->required()
```

If you want a switch style control instead of a box, use a [toggle](06-toggle.md), which stores the same boolean value.


## Placing the label

By default the label sits beside the box, which is what Filament does too. `inline(false)` stacks it above instead, which reads better when the label is a long sentence.

```php
use Oriel\Oriel\Schema\Components\Fields\Checkbox;

Checkbox::make('terms')
    ->label('I have read the terms of service and accept them')
    ->inline(false)
```

Under an `inlineLabel()` container the label moves to its own column and the box sits beside it in the wide one, so `inline()` has no effect on that field. See [Field chrome](27-field-chrome.md#putting-labels-beside-their-fields).

There is no `accepted()`. Filament's is a validation rule rather than a presentation option, so it belongs in your FormRequest as `'terms' => 'accepted'`. See [Validation](07-validation.md).

Design rationale: [ADR-0005 Forms wire protocol](../adr/0005-forms-wire-protocol.md).

Related pages: [Toggle](06-toggle.md), [Validation](07-validation.md), [Forms getting started](01-getting-started.md).
