# Text

Text renders a run of inline text. It is the leaf you reach for whenever you need a sentence, a label, or a caption inside a larger layout.

```php
use Oriel\Oriel\Schema\Components\Text;

Text::make('We will only use this to reply.')
```

The first argument to `make()` is the content. You can also set it explicitly with `content()`.

## Setting the content

`content()` sets the text to display. It is equivalent to passing the text to `make()`.

```php
use Oriel\Oriel\Schema\Components\Text;

Text::make()
    ->content('Last updated just now')
```

## Coloring the text

`color()` tints the text with one of the shared Oriel palette names: `gray`, `danger`, `success`, `warning`, or `info`. When you omit it, or pass `primary`, the text keeps the color of its surroundings, so a label inside a colored badge stays readable.

```php
use Oriel\Oriel\Schema\Components\Text;

Text::make('Payment overdue')
    ->color('danger')
```

Text colors map to foreground tokens rather than filled surfaces, so `gray` reads as muted text and `danger` as destructive colored text. The palette is defined in [Theming](../08-theming.md), where a host can override any color.

Design rationale: [ADR-0008 Actions](../adr/0008-actions.md), where the shared color vocabulary was introduced, and [ADR-0010 Theming and tokens](../adr/0010-theming.md), which added text color.

Related pages: [Badge](05-badge.md), [Heading](03-heading.md), [Theming](../08-theming.md).
