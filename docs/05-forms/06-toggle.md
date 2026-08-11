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


## Showing an icon in the switch

`onIcon()` and `offIcon()` put an icon inside the switch, one per state, named from the icon registry.

```php
use Oriel\Oriel\Schema\Components\Fields\Toggle;

Toggle::make('published')
    ->label('Published')
    ->onIcon('check')
    ->offIcon('circle-x')
```

The icons are decorative and hidden from assistive technology. The switch already announces whether it is on, so an icon that announced it too would say the state twice.

## Colouring the switch

`onColor()` and `offColor()` set the track colour per state, from the shared colour vocabulary (`primary`, `danger`, `success`, `warning`, `info`, `gray`). The defaults are `primary` when on and `gray` when off.

```php
use Oriel\Oriel\Schema\Components\Fields\Toggle;

Toggle::make('published')
    ->label('Published')
    ->onColor('success')
    ->offColor('danger')
```

Both options work the same way on a [ToggleColumn](../10-tables/02-columns.md) in a table, because they are one shared capability rather than two.

Design rationale: [ADR-0006 Choice fields](../adr/0006-choice-fields.md).

Related pages: [Checkbox](05-checkbox.md), [Validation](07-validation.md), [Forms getting started](01-getting-started.md).
