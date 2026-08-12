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


## Growing the field as the user types

`autosize()` makes the field grow to fit its content, so a long message stops needing a scroll inside a fixed box. `rows()` still sets the starting height, which becomes the minimum.

```php
use Oriel\Oriel\Schema\Components\Fields\Textarea;

Textarea::make('message')
    ->label('Message')
    ->rows(3)
    ->autosize()
```

Filament reaches this with a resize observer and some height arithmetic in JavaScript. Oriel uses the CSS `field-sizing` property instead, which needs no observer and no layout measurement. Where a browser does not support it the field simply keeps its `rows()` height, which is the ordinary rendering rather than a broken one.

**This changed in ADR-0060, and it may change what your existing textareas do.** The underlying component Oriel renders had always been set to grow with its content, so every textarea autosized whether you asked for it or not, and `rows()` behaved as a starting height rather than a fixed one. That was an inherited default rather than a decision, and it matched neither of Filament's two states. From ADR-0060 a textarea keeps the height `rows()` gives it unless you call `autosize()`. If you were relying on the old behaviour, add `->autosize()`.

## Limiting the length

`maxLength()` and `minLength()` set the browser's own `maxlength` and `minlength` attributes, which stop the field accepting more (or fewer) characters as the user types.

```php
use Oriel\Oriel\Schema\Components\Fields\Textarea;

Textarea::make('summary')
    ->label('Summary')
    ->maxLength(500)
```

These are input constraints, not validation. Your FormRequest is still the authority on what the server accepts, exactly as it is for every other field (see [Validation](07-validation.md)). Someone who defeats the attribute still meets your rules.

There is no `cols()`. Filament has one, and its own stylesheet makes every textarea full width unconditionally, so the attribute it writes can never change what you see. Set the width with the layout instead, through `columnSpan()` on a [grid](../04-components/06-grid.md).

Design rationale: [ADR-0005 Forms wire protocol](../adr/0005-forms-wire-protocol.md).

Related pages: [Text input](02-text-input.md), [Validation](07-validation.md), [Forms getting started](01-getting-started.md).
