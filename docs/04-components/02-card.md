# Card

A card groups related content inside a bordered surface. It has a body for its main content and an optional header for a title or summary.

```php
use Oriel\Oriel\Schema\Components\Card;
use Oriel\Oriel\Schema\Components\Text;

Card::make()
    ->schema([
        Text::make('Your trial ends in 7 days.'),
    ])
```

## Adding body content

Pass the card's main content to `schema()`. The content stacks vertically inside the card body.

```php
use Oriel\Oriel\Schema\Components\Card;
use Oriel\Oriel\Schema\Components\Text;

Card::make()
    ->schema([
        Text::make('Name: Ada Lovelace'),
        Text::make('Plan: Pro'),
    ])
```

## Adding a header

`header()` fills the card's header region. It takes its own array of components, separate from the body, so a heading in the header sits above the body content.

```php
use Oriel\Oriel\Schema\Components\Card;
use Oriel\Oriel\Schema\Components\Heading;
use Oriel\Oriel\Schema\Components\Text;

Card::make()
    ->header([
        Heading::make('Billing')->level(2),
    ])
    ->schema([
        Text::make('Your next invoice is due on the 1st.'),
    ])
```

The header is a named region on the wire, which is why it takes its own component array rather than a plain string. When you omit `header()`, the card renders with body content only.

Design rationale: [ADR-0004 Container layout defaults](../adr/0004-container-layout-defaults.md) and [ADR-0003 Component sourcing and styling](../adr/0003-component-sourcing-and-styling.md).

Related pages: [Stack](01-stack.md), [Heading](03-heading.md), [Rendering schemas](../03-rendering-schemas.md).
