# Toggle

A toggle collects a single on or off answer and renders a switch. It stores the same boolean value as a [checkbox](05-checkbox.md), so the choice between them is about affordance: a switch suits a setting the user turns on or off, while a checkbox suits an agreement.

```php
use Oriel\Oriel\Schema\Components\Fields\Toggle;

Toggle::make('notifications')
    ->label('Enable notifications')
```

The first argument to `make()` is the field `name`, which holds a boolean value in form state.

## Turning the switch on by default

`default()` starts the switch on. When you omit it, the switch starts off.

```php
use Oriel\Oriel\Schema\Components\Fields\Toggle;

Toggle::make('notifications')
    ->label('Enable notifications')
    ->default()
```

## Shared options

A toggle supports `label()`, `helperText()`, `required()`, `live()`, and `disabled()`, which behave as they do on a [checkbox](05-checkbox.md). A live toggle validates the moment it is switched.

```php
use Oriel\Oriel\Schema\Components\Fields\Toggle;

Toggle::make('subscribe')
    ->label('Keep me posted about product news')
    ->helperText('You can turn this off at any time.')
```

Design rationale: [ADR-0006 Choice fields](../adr/0006-choice-fields.md).

Related pages: [Checkbox](05-checkbox.md), [Validation](07-validation.md), [Forms getting started](01-getting-started.md).
