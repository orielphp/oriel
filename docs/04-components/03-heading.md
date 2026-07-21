# Heading

A heading renders a title. It carries the heading text and a level that sets both the HTML heading tag and its visual size.

```php
use Oriel\Oriel\Schema\Components\Heading;

Heading::make('Your account')
```

The first argument to `make()` is the heading text. You can also set it explicitly with `content()`.

## Setting the text

`content()` sets the text the heading displays. It is equivalent to passing the text to `make()`.

```php
use Oriel\Oriel\Schema\Components\Heading;

Heading::make()
    ->content('Billing history')
```

## Setting the level

`level()` chooses the heading level, from `1` to `6`. The level sets the rendered tag (a level of `1` renders an `h1`) and its size. When you omit it, the heading renders at level `2`.

```php
use Oriel\Oriel\Schema\Components\Heading;

Heading::make('Overview')
    ->level(1)
```

Design rationale: [ADR-0003 Component sourcing and styling](../adr/0003-component-sourcing-and-styling.md).

Related pages: [Text](04-text.md), [Section](02-section.md).
