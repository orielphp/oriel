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

Design rationale: [ADR-0005 Forms wire protocol](../adr/0005-forms-wire-protocol.md).

Related pages: [Toggle](06-toggle.md), [Validation](07-validation.md), [Forms getting started](01-getting-started.md).
