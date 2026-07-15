# Textarea

A textarea collects several lines of text, such as a message or a description. It shares every option of the [text input](02-text-input.md) and adds control over its height.

```php
use Oriel\Oriel\Schema\Components\Fields\Textarea;

Textarea::make('message')
    ->label('Message')
```

The first argument to `make()` is the field `name`, which ties the value, its rule, and any error together.

## Setting the height

`rows()` sets how many lines of text the field shows before it scrolls.

```php
use Oriel\Oriel\Schema\Components\Fields\Textarea;

Textarea::make('message')
    ->label('Message')
    ->rows(6)
```

## Shared options

A textarea supports the same `label()`, `placeholder()`, `helperText()`, `default()`, `required()`, `live()`, and `disabled()` options as a text input. See [Text input](02-text-input.md) for each of them.

```php
use Oriel\Oriel\Schema\Components\Fields\Textarea;

Textarea::make('message')
    ->label('Message')
    ->placeholder('How can we help?')
    ->rows(6)
    ->required()
```

Design rationale: [ADR-0005 Forms wire protocol](../adr/0005-forms-wire-protocol.md).

Related pages: [Text input](02-text-input.md), [Validation](07-validation.md), [Forms getting started](01-getting-started.md).
